<?php

declare(strict_types=1);

namespace Infrastructure\Payments\OrangeMoney;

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

/**
 * Orange Money "Web Payment" (Orange Developer API) for Cameroon.
 *
 * ASSUMPTIONS to confirm against the Orange Cameroon merchant contract (see README.md):
 *  - token: POST token_url, Basic base64(client_id:client_secret), grant_type=client_credentials;
 *  - init: POST webpayment_path -> 201 {pay_token, payment_url, notif_token};
 *  - status: POST status_path {order_id, amount, pay_token} -> {status, txnid};
 *    statuses INITIATED/PENDING/SUCCESS/FAILED/EXPIRED;
 *  - notification: POST to notif_url with {status, notif_token, txnid} (JSON or form);
 *  - Orange refuses a reused order_id, so idempotent retries are served from the cache.
 *
 * The provider reference is self-contained "order_id|amount|pay_token" because the status
 * endpoint needs all three and the port only hands us the reference back.
 */
final class OrangeMoneyGateway implements PaymentGateway
{
    public const PROVIDER = 'orange_money';

    private readonly ProviderHttp $http;

    /**
     * @param  array<string, mixed>  $config  config('payments.orange_money')
     */
    public function __construct(
        private readonly array $config,
        private readonly Cache $cache,
    ) {
        $this->http = new ProviderHttp(self::PROVIDER, $config);
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function initiate(PaymentRequest $request): InitiationResult
    {
        $cacheKey = 'payments:orange_money:init:'.hash('sha256', $request->reference);
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached) && ($cached['amount'] ?? null) === $request->amountMinor) {
            return new InitiationResult($cached['ref'], $cached['url'], $cached['notif'], ['idempotent_replay' => true]);
        }

        $merchantKey = (string) ($this->config['merchant_key'] ?? '');
        if ($merchantKey === '') {
            throw ProviderUnavailable::misconfigured(self::PROVIDER, 'merchant_key');
        }
        $returnUrl = $request->returnUrl ?? $request->callbackUrl;
        $body = [
            'merchant_key' => $merchantKey,
            'currency' => (string) ($this->config['wire_currency'] ?: $request->currency),
            'order_id' => $request->reference,
            // XAF has no minor unit; Orange takes an integer amount (ASSUMPTION for CM).
            'amount' => $request->amountMinor,
            'return_url' => $returnUrl,
            'cancel_url' => (string) ($this->config['cancel_url'] ?: $returnUrl),
            'notif_url' => $request->callbackUrl,
            'lang' => (string) ($this->config['lang'] ?? 'fr'),
            'reference' => mb_substr($request->description, 0, 30), // label shown to the payer (ASSUMPTION: short)
        ];

        $response = $this->authorized('webpayment', fn (PendingRequest $http) => $http
            ->post($this->url((string) $this->config['webpayment_path']), $body));

        if (! $response->successful()) {
            throw ProviderUnavailable::httpError(self::PROVIDER, 'webpayment', $response->status());
        }
        $payToken = $response->json('pay_token');
        $paymentUrl = $response->json('payment_url');
        $notifToken = $response->json('notif_token');
        if (! is_string($payToken) || $payToken === '' || ! is_string($paymentUrl) || ! is_string($notifToken) || $notifToken === '') {
            throw ProviderUnavailable::badResponse(self::PROVIDER, 'webpayment', 'missing pay_token/payment_url/notif_token');
        }

        $ref = self::composeReference($request->reference, $request->amountMinor, $payToken);
        $this->cache->put($cacheKey, [
            'ref' => $ref, 'url' => $paymentUrl, 'notif' => $notifToken, 'amount' => $request->amountMinor,
        ], (int) ($this->config['initiation_ttl'] ?? 86400));

        return new InitiationResult(
            providerReference: $ref,
            redirectUrl: $paymentUrl,
            notificationSecret: $notifToken,
            raw: [
                'http_status' => $response->status(),
                'request' => Redactor::redact($body),
                'response' => $this->http->redactedJson($response),
            ],
        );
    }

    public function fetchStatus(string $providerReference): ProviderStatus
    {
        [$orderId, $amount, $payToken] = self::parseReference($providerReference);

        $response = $this->authorized('transactionstatus', fn (PendingRequest $http) => $http
            ->post($this->url((string) $this->config['status_path']), [
                'order_id' => $orderId,
                'amount' => $amount,
                'pay_token' => $payToken,
            ]));

        if (! $response->successful()) {
            throw ProviderUnavailable::httpError(self::PROVIDER, 'transactionstatus', $response->status());
        }
        $raw = $response->json('status');
        if (! is_string($raw) || $raw === '') {
            throw ProviderUnavailable::badResponse(self::PROVIDER, 'transactionstatus', 'no status');
        }
        $status = self::mapStatus($raw);
        $txnid = $response->json('txnid');

        return new ProviderStatus(
            status: $status,
            // Orange's status body does not echo the amount: we report the amount we queried with,
            // which Orange matched against order_id + pay_token (ASSUMPTION).
            amountMinor: $amount,
            currency: null,
            failureReason: $status === ProviderStatus::FAILED ? strtoupper($raw) : null,
            providerTransactionId: is_scalar($txnid) && $txnid !== '' ? (string) $txnid : null,
            raw: $this->http->redactedJson($response),
        );
    }

    public function verifyNotification(Request $request, ?string $expectedSecret): ProviderNotification
    {
        $payload = $request->isJson() ? $request->json()->all() : $request->request->all();
        $token = $payload['notif_token'] ?? null;

        if ($expectedSecret === null || $expectedSecret === '' || ! is_string($token) || ! hash_equals($expectedSecret, $token)) {
            throw new InvalidNotification('orange_money: notif_token mismatch');
        }

        $claimed = $payload['status'] ?? null;
        if (! is_string($claimed) || $claimed === '') {
            throw new InvalidNotification('orange_money: notification without status');
        }
        $txnid = isset($payload['txnid']) && is_scalar($payload['txnid']) ? (string) $payload['txnid'] : '';

        // The notification carries neither order_id nor pay_token: the intent is identified by
        // the per-intent callback URL, and its stored provider reference is used for fetchStatus.
        // We therefore report the Orange txnid here (empty if absent).
        return new ProviderNotification(
            eventId: $txnid !== ''
                ? 'om:'.$txnid.':'.strtoupper($claimed)
                : 'om:'.hash('sha256', $request->getContent()),
            providerReference: $txnid,
            claimedStatus: self::mapStatus($claimed),
            payload: Redactor::redact($payload),
        );
    }

    public static function composeReference(string $orderId, int $amount, string $payToken): string
    {
        return $orderId.'|'.$amount.'|'.$payToken;
    }

    /**
     * @return array{0: string, 1: int, 2: string}
     */
    public static function parseReference(string $reference): array
    {
        $parts = explode('|', $reference, 3);
        if (count($parts) !== 3 || $parts[0] === '' || ! ctype_digit($parts[1]) || $parts[2] === '') {
            throw new ProviderUnavailable(self::PROVIDER, 'orange_money: invalid provider reference', false);
        }

        return [$parts[0], (int) $parts[1], $parts[2]];
    }

    private static function mapStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'SUCCESS', 'SUCCESSFULL', 'SUCCESSFUL' => ProviderStatus::SUCCEEDED,
            'INITIATED', 'PENDING' => ProviderStatus::PENDING,
            default => ProviderStatus::FAILED, // FAILED, EXPIRED, CANCELLED
        };
    }

    /**
     * @param  \Closure(PendingRequest): Response  $call
     */
    private function authorized(string $operation, \Closure $call): Response
    {
        $send = fn () => $this->http->send($operation, fn (PendingRequest $http) => $call($http->asJson()->withToken($this->token())));
        $response = $send();
        if ($response->status() === 401) {
            $this->cache->forget($this->tokenCacheKey());
            $response = $send();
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

        $id = (string) ($this->config['client_id'] ?? '');
        $secret = (string) ($this->config['client_secret'] ?? '');
        if ($id === '' || $secret === '') {
            throw ProviderUnavailable::misconfigured(self::PROVIDER, 'client_id/client_secret');
        }

        $response = $this->http->send('token', fn (PendingRequest $http) => $http
            ->withBasicAuth($id, $secret)
            ->asForm()
            ->post((string) $this->config['token_url'], ['grant_type' => 'client_credentials']));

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
        return 'payments:orange_money:token:'.hash('sha256', (string) ($this->config['client_id'] ?? ''));
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config['base_url'], '/').'/'.ltrim($path, '/');
    }
}
