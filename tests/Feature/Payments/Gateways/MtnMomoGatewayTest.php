<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Gateways;

use Domain\Payments\Gateway\InvalidNotification;
use Domain\Payments\Gateway\PaymentGateway;
use Domain\Payments\Gateway\PaymentRequest;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Infrastructure\Payments\MtnMomo\MtnMomoGateway;
use Infrastructure\Payments\ProviderUnavailable;
use Tests\TestCase;

final class MtnMomoGatewayTest extends TestCase
{
    private const BASE = 'https://momo.test';

    private const REF = '01JABCDEF0123456789XYZABCD';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payments.mtn_momo' => array_merge((array) config('payments.mtn_momo'), [
                'base_url' => self::BASE,
                'target_environment' => 'sandbox',
                'subscription_key' => 'sub-key-secret',
                'api_user' => 'f1db798c-98df-4bcf-83f1-e2b5a8b2a1a1',
                'api_key' => 'api-key-secret',
                'callback_ips' => [],
                'allow_empty_callback_ips' => true,
                'retries' => 1,
                'retry_sleep_ms' => 0,
            ]),
        ]);
        $this->app->forgetInstance(MtnMomoGateway::class);
        Cache::flush();
    }

    private function gateway(bool $production = false): MtnMomoGateway
    {
        return new MtnMomoGateway((array) config('payments.mtn_momo'), Cache::store(), $production);
    }

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/Payments/mtn/{$name}.json")), true);
    }

    private function request(): PaymentRequest
    {
        return new PaymentRequest(self::REF, 5000, 'XAF', '237670000001', 'Cotisation 2026', 'https://fecapme.test/webhooks/payments/mtn/x/y');
    }

    public function test_it_is_registered_by_provider_key_and_tag(): void
    {
        $this->assertInstanceOf(MtnMomoGateway::class, app('payments.gateway.mtn_momo'));
        $this->assertSame('mtn_momo', app('payments.gateway.mtn_momo')->provider());
        $tagged = collect(app()->tagged('payments.gateways'))->map(fn (PaymentGateway $g) => $g->provider())->all();
        $this->assertContains('mtn_momo', $tagged);
    }

    public function test_initiate_sends_requesttopay_with_deterministic_reference(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::response('', 202),
        ]);

        $result = $this->gateway()->initiate($this->request());

        $this->assertSame(MtnMomoGateway::referenceIdFor(self::REF), $result->providerReference);
        $this->assertNull($result->redirectUrl);
        $this->assertStringNotContainsString('237670000001', json_encode($result->raw));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::BASE.'/collection/token/'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('f1db798c-98df-4bcf-83f1-e2b5a8b2a1a1:api-key-secret'))
            && $r->hasHeader('Ocp-Apim-Subscription-Key', 'sub-key-secret'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::BASE.'/collection/v1_0/requesttopay'
            && $r->hasHeader('X-Reference-Id', $result->providerReference)
            && $r->hasHeader('X-Target-Environment', 'sandbox')
            && $r->hasHeader('X-Callback-Url', 'https://fecapme.test/webhooks/payments/mtn/x/y')
            && $r->hasHeader('Authorization', 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSMjU2In0.sandbox')
            && $r['amount'] === '5000' && $r['currency'] === 'XAF' && $r['externalId'] === self::REF
            && $r['payer'] === ['partyIdType' => 'MSISDN', 'partyId' => '237670000001']);
    }

    public function test_token_is_cached_between_calls(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay/*' => Http::response($this->fixture('status_pending')),
        ]);
        $ref = MtnMomoGateway::referenceIdFor(self::REF);

        $this->gateway()->fetchStatus($ref);
        $this->gateway()->fetchStatus($ref);

        Http::assertSentCount(3);
    }

    public function test_idempotent_retry_reuses_reference_and_accepts_409(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::sequence()
                ->push('', 202)
                ->push($this->fixture('requesttopay_conflict'), 409),
        ]);

        $first = $this->gateway()->initiate($this->request());
        $second = $this->gateway()->initiate($this->request());

        $this->assertSame($first->providerReference, $second->providerReference);
        $ids = collect(Http::recorded())->map(fn ($p) => $p[0]->header('X-Reference-Id')[0] ?? null)->filter()->unique();
        $this->assertCount(1, $ids);
    }

    public function test_401_drops_cached_token_and_retries_once(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::sequence()
                ->push(['access_token' => 'stale-token', 'expires_in' => 3600])
                ->push(['access_token' => 'fresh-token', 'expires_in' => 3600]),
            self::BASE.'/collection/v1_0/requesttopay' => Http::sequence()->push('', 401)->push('', 202),
        ]);

        $this->gateway()->initiate($this->request());

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/requesttopay') && $r->hasHeader('Authorization', 'Bearer fresh-token'));
        Http::assertSentCount(4);
    }

    public function test_persistent_401_is_provider_unavailable(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::response('', 401),
        ]);

        $this->expectException(ProviderUnavailable::class);
        $this->gateway()->initiate($this->request());
    }

    public function test_fetch_status_successful(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay/*' => Http::response($this->fixture('status_successful')),
        ]);

        $status = $this->gateway()->fetchStatus(MtnMomoGateway::referenceIdFor(self::REF));

        $this->assertSame(ProviderStatus::SUCCEEDED, $status->status);
        $this->assertSame(5000, $status->amountMinor);
        $this->assertSame('XAF', $status->currency);
        $this->assertSame('1867385102', $status->providerTransactionId);
        $this->assertSame('*********001', $status->raw['payer']['partyId']);
    }

    public function test_fetch_status_pending(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay/*' => Http::response($this->fixture('status_pending')),
        ]);

        $this->assertSame(ProviderStatus::PENDING, $this->gateway()->fetchStatus(MtnMomoGateway::referenceIdFor(self::REF))->status);
    }

    public function test_fetch_status_failed_carries_reason(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay/*' => Http::response($this->fixture('status_failed')),
        ]);

        $status = $this->gateway()->fetchStatus(MtnMomoGateway::referenceIdFor(self::REF));

        $this->assertSame(ProviderStatus::FAILED, $status->status);
        $this->assertSame('APPROVAL_REJECTED', $status->failureReason);
    }

    public function test_eur_sandbox_amounts_use_two_decimals(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::response('', 202),
        ]);

        $this->gateway()->initiate(new PaymentRequest(self::REF, 1205, 'EUR', '46733123450', 'x', 'https://cb.test'));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/requesttopay') && $r['amount'] === '12.05');
    }

    public function test_timeout_is_provider_unavailable_after_retries(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: timed out');
        });

        try {
            $this->gateway()->initiate($this->request());
            $this->fail('expected ProviderUnavailable');
        } catch (ProviderUnavailable $e) {
            $this->assertTrue($e->retryable);
            $this->assertStringNotContainsString('api-key-secret', $e->getMessage());
        }
        $this->assertSame(2, $calls); // 1 + retries(1), connect errors only
    }

    public function test_5xx_is_not_retried_and_is_provider_unavailable(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::response('', 503),
        ]);

        try {
            $this->gateway()->initiate($this->request());
            $this->fail('expected ProviderUnavailable');
        } catch (ProviderUnavailable $e) {
            $this->assertSame(503, $e->httpStatus);
        }
        Http::assertSentCount(2);
    }

    public function test_400_is_non_retryable(): void
    {
        Http::fake([
            self::BASE.'/collection/token/' => Http::response($this->fixture('token')),
            self::BASE.'/collection/v1_0/requesttopay' => Http::response(['code' => 'INVALID_PAYER'], 400),
        ]);

        try {
            $this->gateway()->initiate($this->request());
            $this->fail('expected ProviderUnavailable');
        } catch (ProviderUnavailable $e) {
            $this->assertFalse($e->retryable);
        }
    }

    private function mtnCallback(string $ip, ?array $body = null): Request
    {
        return Request::create('/webhooks/payments/mtn_momo', 'POST', [], [], [], [
            'REMOTE_ADDR' => $ip, 'CONTENT_TYPE' => 'application/json',
        ], json_encode($body ?? $this->fixture('callback_successful')));
    }

    public function test_valid_notification_from_allowlisted_ip(): void
    {
        config(['payments.mtn_momo.callback_ips' => ['196.201.0.0/16']]);

        $n = $this->gateway()->verifyNotification($this->mtnCallback('196.201.12.7'), null);

        $ref = MtnMomoGateway::referenceIdFor(self::REF);
        $this->assertSame($ref, $n->providerReference);
        $this->assertSame(ProviderStatus::SUCCEEDED, $n->claimedStatus);
        $this->assertSame($ref.':SUCCESSFUL', $n->eventId);
    }

    public function test_notification_from_unlisted_ip_is_rejected(): void
    {
        config(['payments.mtn_momo.callback_ips' => ['196.201.0.0/16']]);

        $this->expectException(InvalidNotification::class);
        $this->gateway()->verifyNotification($this->mtnCallback('8.8.8.8'), null);
    }

    public function test_empty_allowlist_is_skipped_outside_production_only(): void
    {
        $this->assertSame(ProviderStatus::SUCCEEDED, $this->gateway()->verifyNotification($this->mtnCallback('8.8.8.8'), null)->claimedStatus);

        $this->expectException(InvalidNotification::class);
        $this->gateway(production: true)->verifyNotification($this->mtnCallback('8.8.8.8'), null);
    }

    public function test_empty_allowlist_is_rejected_outside_production_unless_explicitly_allowed(): void
    {
        config(['payments.mtn_momo.allow_empty_callback_ips' => false]);

        $this->expectException(InvalidNotification::class);
        $this->gateway()->verifyNotification($this->mtnCallback('8.8.8.8'), null);
    }

    public function test_explicit_empty_allowlist_opt_in_is_ignored_in_production(): void
    {
        config(['payments.mtn_momo.allow_empty_callback_ips' => true]);

        $this->expectException(InvalidNotification::class);
        $this->gateway(production: true)->verifyNotification($this->mtnCallback('8.8.8.8'), null);
    }

    public function test_notification_without_status_is_invalid(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->gateway()->verifyNotification($this->mtnCallback('1.1.1.1', ['externalId' => self::REF]), null);
    }

    public function test_replayed_notification_has_the_same_event_id(): void
    {
        $a = $this->gateway()->verifyNotification($this->mtnCallback('1.1.1.1'), null);
        $b = $this->gateway()->verifyNotification($this->mtnCallback('1.1.1.1'), null);

        $this->assertSame($a->eventId, $b->eventId);
    }

    public function test_sandbox_provision_command_prints_credentials(): void
    {
        Http::fake([
            self::BASE.'/v1_0/apiuser' => Http::response('', 201),
            self::BASE.'/v1_0/apiuser/*/apikey' => Http::response(['apiKey' => 'new-sandbox-key'], 201),
        ]);

        $this->artisan('payments:mtn-sandbox-provision')
            ->expectsOutputToContain('MTN_MOMO_API_KEY=new-sandbox-key')
            ->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::BASE.'/v1_0/apiuser'
            && $r['providerCallbackHost'] === 'localhost' && $r->hasHeader('X-Reference-Id'));
    }

    public function test_sandbox_provision_refuses_production(): void
    {
        config(['payments.mtn_momo.target_environment' => 'mtncameroon']);
        Http::fake();

        $this->artisan('payments:mtn-sandbox-provision')->assertFailed();
        Http::assertNothingSent();
    }
}
