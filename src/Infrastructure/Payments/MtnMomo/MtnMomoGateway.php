<?php

declare(strict_types=1);

namespace Infrastructure\Payments\MtnMomo;

use Closure;
use Domain\Payments\Gateway\InitiationResult;
use Domain\Payments\Gateway\InvalidNotification;
use Domain\Payments\Gateway\PaymentGateway;
use Domain\Payments\Gateway\PaymentRequest;
use Domain\Payments\Gateway\ProviderNotification;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Infrastructure\Payments\ProviderHttp;
use Infrastructure\Payments\ProviderUnavailable;
use Infrastructure\Payments\Redactor;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * MTN MoMo Open API, Collections product (direct integration).
 *
 * Based on the public momodeveloper.mtn.com docs. ASSUMPTIONS to confirm with MTN Cameroon:
 *  - production base URL and X-Target-Environment "mtncameroon";
 *  - XAF amounts are sent as integer strings (no decimals);
 *  - requesttopay answers 202 on accept and 409 on a duplicate X-Reference-Id;
 *  - statuses beyond PENDING/SUCCESSFUL/FAILED (e.g. REJECTED, TIMEOUT, EXPIRED) mean failure;
 *  - callbacks are unsigned and come from a fixed set of source IPs MTN will publish to us;
 *  - the callback body mirrors the GET requesttopay body (externalId, status, financialTransactionId).
 */
final class MtnMomoGateway implements PaymentGateway
{
    public const PROVIDER = 'mtn_momo';

    /** Fixed namespace so X-Reference-Id = UUIDv5(our reference) is stable across retries and deploys. */
    private const REFERENCE_NAMESPACE = 'b0c6f0f4-6a8f-5e0e-9d1e-6f8a2a0c7e11';

    private readonly ProviderHttp $http;

    /**
     * @param  array<string, mixed>  $config  config('payments.mtn_momo')
     */
    public function __construct(
        private readonly array $config,
        private readonly Cache $cache,
        private readonly bool $production,
    ) {
        $this->http = new ProviderHttp(self::PROVIDER, $config);
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    /** Deterministic MTN X-Reference-Id for our intent reference. */
    public static function referenceIdFor(string $reference): string
    {
        return Uuid::uuid5(self::REFERENCE_NAMESPACE, 'fecapme:mtn_momo:'.$reference)->toString();
    }

    public function initiate(PaymentRequest $request): InitiationResult
    {
        $referenceId = self::referenceIdFor($request->reference);
        $body = [
            'amount' => $this->toWireAmount($request->amountMinor, $request->currency),
            'currency' => $request->currency,
            'externalId' => $request->reference,
            'payer' => ['partyIdType' => 'MSISDN', 'partyId' => $request->msisdn],
            // MTN limits these free-text fields (ASSUMPTION: 160 chars, confirm).
            'payerMessage' => mb_substr($request->description, 0, 160),
            'payeeNote' => mb_substr($request->description, 0, 160),
        ];

        $response = $this->authorized('requesttopay', fn (PendingRequest $http, string $token) => $http
            ->withToken($token)
            ->withHeaders([
                'X-Reference-Id' => $referenceId,
                'X-Target-Environment' => $this->targetEnvironment(),
                'X-Callback-Url' => $request->callbackUrl,
                'Ocp-Apim-Subscription-Key' => $this->subscriptionKey(),
            ])
            ->post($this->url('/collection/v1_0/requesttopay'), $body));

        // 202 = accepted; 409 = this X-Reference-Id already exists, i.e. an earlier attempt of
        // the same intent got through (idempotent retry).
        if ($response->status() !== 202 && $response->status() !== 409) {
            throw ProviderUnavailable::httpError(self::PROVIDER, 'requesttopay', $response->status());
        }

        return new InitiationResult(
            providerReference: $referenceId,
            redirectUrl: null,
            notificationSecret: null,
            raw: [
                'http_status' => $response->status(),
                'request' => Redactor::redact($body),
                'response' => $this->http->redactedJson($response),
            ],
        );
    }

    public function fetchStatus(string $providerReference): ProviderStatus
    {
        if (! Uuid::isValid($providerReference)) {
            throw new ProviderUnavailable(self::PROVIDER, 'mtn_momo: invalid provider reference', false);
        }

        $response = $this->authorized('requesttopay.status', fn (PendingRequest $http, string $token) => $http
            ->withToken($token)
            ->withHeaders([
                'X-Target-Environment' => $this->targetEnvironment(),
                'Ocp-Apim-Subscription-Key' => $this->subscriptionKey(),
            ])
            ->get($this->url('/collection/v1_0/requesttopay/'.$providerReference)));

        if (! $response->successful()) {
            throw ProviderUnavailable::httpError(self::PROVIDER, 'requesttopay.status', $response->status());
        }

        $json = $response->json();
        if (! is_array($json) || ! isset($json['status']) || ! is_string($json['status'])) {
            throw ProviderUnavailable::badResponse(self::PROVIDER, 'requesttopay.status', 'no status');
        }

        $status = $this->mapStatus($json['status']);
        $currency = isset($json['currency']) && is_string($json['currency']) ? $json['currency'] : null;

        return new ProviderStatus(
            status: $status,
            amountMinor: isset($json['amount']) && $currency !== null ? $this->fromWireAmount((string) $json['amount'], $currency) : null,
            currency: $currency,
            failureReason: $status === ProviderStatus::FAILED ? $this->reason($json) : null,
            providerTransactionId: isset($json['financialTransactionId']) ? (string) $json['financialTransactionId'] : null,
            raw: Redactor::redact($json),
        );
    }

    public function verifyNotification(Request $request, ?string $expectedSecret): ProviderNotification
    {
        // MTN callbacks carry no signature: the only authentication is the source IP (plus the
        // per-intent HMAC callback URL checked by the webhook controller). Always re-query.
        $allowed = array_values(array_filter((array) ($this->config['callback_ips'] ?? [])));
        if ($allowed === []) {
            // Fail closed: an empty allowlist is only tolerated when a non-production
            // environment opts in explicitly (MTN_MOMO_ALLOW_EMPTY_CALLBACK_IPS=true).
            if ($this->production || ($this->config['allow_empty_callback_ips'] ?? false) !== true) {
                throw new InvalidNotification('mtn_momo: callback IP allowlist is empty');
            }
        } elseif (! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            throw new InvalidNotification('mtn_momo: callback from a source IP that is not allowlisted');
        }

        $payload = $request->json()->all();
        $externalId = $payload['externalId'] ?? null;
        $claimed = $payload['status'] ?? null;
        if (! is_string($claimed) || $claimed === '') {
            throw new InvalidNotification('mtn_momo: callback without status');
        }

        // Prefer deriving the reference from our own externalId; fall back to the echoed header.
        $providerReference = is_string($externalId) && $externalId !== ''
            ? self::referenceIdFor($externalId)
            : (string) $request->header('X-Reference-Id', '');
        if (! Uuid::isValid($providerReference)) {
            throw new InvalidNotification('mtn_momo: callback without a usable reference');
        }

        $status = strtoupper($claimed);

        return new ProviderNotification(
            eventId: $providerReference.':'.$status,
            providerReference: $providerReference,
            claimedStatus: $this->mapStatus($status),
            payload: Redactor::redact($payload),
        );
    }

    private function mapStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'SUCCESSFUL' => ProviderStatus::SUCCEEDED,
            'PENDING', 'CREATED', 'ONGOING' => ProviderStatus::PENDING,
            default => ProviderStatus::FAILED, // FAILED, REJECTED, TIMEOUT, EXPIRED (ASSUMPTION)
        };
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function reason(array $json): string
    {
        $reason = $json['reason'] ?? null;
        if (is_array($reason)) {
            $reason = $reason['code'] ?? $reason['message'] ?? null;
        }

        return is_string($reason) && $reason !== '' ? $reason : 'FAILED';
    }

    /**
     * Calls the API with a cached bearer token; on 401 drops the token and retries once.
     *
     * @param  Closure(PendingRequest, string): Response  $call
     */
    private function authorized(string $operation, Closure $call): Response
    {
        $response = $this->http->send($operation, fn (PendingRequest $http) => $call($http, $this->token()));
        if ($response->status() === 401) {
            $this->cache->forget($this->tokenCacheKey());
            $response = $this->http->send($operation, fn (PendingRequest $http) => $call($http, $this->token()));
        }
        if ($response->status() === 401) {
            throw ProviderUnavailable::httpError(self::PROVIDER, $operation, 401);
        }

        return $response;
    }

    private function token(): string
    {
        $cached = $this->cache->get($this->tokenCacheKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $user = (string) ($this->config['api_user'] ?? '');
        $key = (string) ($this->config['api_key'] ?? '');
        if ($user === '' || $key === '') {
            throw ProviderUnavailable::misconfigured(self::PROVIDER, 'api_user/api_key');
        }

        $response = $this->http->send('token', fn (PendingRequest $http) => $http
            ->withBasicAuth($user, $key)
            ->withHeaders(['Ocp-Apim-Subscription-Key' => $this->subscriptionKey()])
            ->post($this->url('/collection/token/')));

        if (! $response->successful()) {
            throw ProviderUnavailable::httpError(self::PROVIDER, 'token', $response->status());
        }
        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw ProviderUnavailable::badResponse(self::PROVIDER, 'token', 'no access_token');
        }

        $ttl = (int) $response->json('expires_in', 3600) - (int) ($this->config['token_ttl_margin'] ?? 60);
        if ($ttl > 0) {
            $this->cache->put($this->tokenCacheKey(), $token, $ttl);
        }

        return $token;
    }

    private function tokenCacheKey(): string
    {
        // Scoped by api user + environment so a key rotation never reuses a stale token.
        return 'payments:mtn_momo:token:'.hash('sha256', $this->targetEnvironment().'|'.($this->config['api_user'] ?? ''));
    }

    private function subscriptionKey(): string
    {
        $key = (string) ($this->config['subscription_key'] ?? '');
        if ($key === '') {
            throw ProviderUnavailable::misconfigured(self::PROVIDER, 'subscription_key');
        }

        return $key;
    }

    private function targetEnvironment(): string
    {
        return (string) ($this->config['target_environment'] ?? 'sandbox');
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config['base_url'], '/').$path;
    }

    private function decimals(string $currency): int
    {
        return (int) (($this->config['currency_decimals'] ?? [])[strtoupper($currency)] ?? 0);
    }

    private function toWireAmount(int $minor, string $currency): string
    {
        $d = $this->decimals($currency);
        if ($d === 0) {
            return (string) $minor;
        }
        $factor = 10 ** $d;

        return intdiv($minor, $factor).'.'.str_pad((string) ($minor % $factor), $d, '0', STR_PAD_LEFT);
    }

    private function fromWireAmount(string $amount, string $currency): ?int
    {
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', trim($amount), $m)) {
            return null;
        }
        $d = $this->decimals($currency);
        $fraction = substr(str_pad($m[2] ?? '', $d, '0'), 0, $d);

        return (int) ($m[1].$fraction);
    }
}
