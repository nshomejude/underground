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
use Infrastructure\Payments\OrangeMoney\OrangeMoneyGateway;
use Infrastructure\Payments\ProviderUnavailable;
use Tests\TestCase;

final class OrangeMoneyGatewayTest extends TestCase
{
    private const BASE = 'https://om.test';

    private const TOKEN_URL = 'https://om.test/oauth/v3/token';

    private const INIT = 'https://om.test/orange-money-webpay/cm/v1/webpayment';

    private const STATUS = 'https://om.test/orange-money-webpay/cm/v1/transactionstatus';

    private const REF = '01JABCDEF0123456789XYZABCD';

    private const PAY_TOKEN = 'v1bnf3stq7tmtk8tgaxpzpajkecbqm8szpvslrhzc9gzbxgoebybgv4ss2adcb4z';

    private const NOTIF = 'dd497bda3b250e536186fc0663f32f40';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'payments.orange_money' => array_merge((array) config('payments.orange_money'), [
                'base_url' => self::BASE,
                'token_url' => self::TOKEN_URL,
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'merchant_key' => 'merchant-key-secret',
                'wire_currency' => null,
                'retries' => 1,
                'retry_sleep_ms' => 0,
            ]),
        ]);
        Cache::flush();
    }

    private function gateway(): OrangeMoneyGateway
    {
        return new OrangeMoneyGateway((array) config('payments.orange_money'), Cache::store());
    }

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/Payments/orange/{$name}.json")), true);
    }

    private function request(int $amount = 5000): PaymentRequest
    {
        return new PaymentRequest(self::REF, $amount, 'XAF', '237690000001', 'Cotisation 2026',
            'https://fecapme.test/webhooks/payments/orange_money/x', 'https://fecapme.test/payments/x');
    }

    private function reference(): string
    {
        return OrangeMoneyGateway::composeReference(self::REF, 5000, self::PAY_TOKEN);
    }

    public function test_it_is_registered_by_provider_key_and_tag(): void
    {
        $this->assertSame('orange_money', app('payments.gateway.orange_money')->provider());
        $tagged = collect(app()->tagged('payments.gateways'))->map(fn (PaymentGateway $g) => $g->provider())->all();
        $this->assertContains('orange_money', $tagged);
    }

    public function test_initiate_creates_web_payment(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::INIT => Http::response($this->fixture('webpayment_created'), 201),
        ]);

        $result = $this->gateway()->initiate($this->request());

        $this->assertSame($this->reference(), $result->providerReference);
        $this->assertStringStartsWith('https://webpayment-qualif.orange-money.com/payment/', $result->redirectUrl);
        $this->assertSame(self::NOTIF, $result->notificationSecret);
        $json = json_encode($result->raw);
        $this->assertStringNotContainsString(self::NOTIF, $json);
        $this->assertStringNotContainsString('merchant-key-secret', $json);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::TOKEN_URL
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('client-id:client-secret'))
            && $r['grant_type'] === 'client_credentials');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::INIT
            && $r->hasHeader('Authorization', 'Bearer om-sandbox-token-abc')
            && $r['merchant_key'] === 'merchant-key-secret' && $r['order_id'] === self::REF
            && $r['amount'] === 5000 && $r['currency'] === 'XAF'
            && $r['notif_url'] === 'https://fecapme.test/webhooks/payments/orange_money/x'
            && $r['return_url'] === 'https://fecapme.test/payments/x'
            && $r['cancel_url'] === 'https://fecapme.test/payments/x' && $r['lang'] === 'fr');
    }

    public function test_wire_currency_override_for_dev_environment(): void
    {
        config(['payments.orange_money.wire_currency' => 'OUV']);
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::INIT => Http::response($this->fixture('webpayment_created'), 201),
        ]);

        $this->gateway()->initiate($this->request());

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::INIT && $r['currency'] === 'OUV');
    }

    public function test_idempotent_retry_does_not_create_a_second_payment(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::INIT => Http::response($this->fixture('webpayment_created'), 201),
        ]);

        $a = $this->gateway()->initiate($this->request());
        $b = $this->gateway()->initiate($this->request());

        $this->assertSame($a->providerReference, $b->providerReference);
        $this->assertSame($a->notificationSecret, $b->notificationSecret);
        $this->assertCount(1, collect(Http::recorded())->filter(fn ($p) => $p[0]->url() === self::INIT));
    }

    public function test_401_refreshes_token_once(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::sequence()
                ->push(['access_token' => 'stale', 'expires_in' => 3600])
                ->push(['access_token' => 'fresh', 'expires_in' => 3600]),
            self::STATUS => Http::sequence()->push('', 401)->push($this->fixture('status_success')),
        ]);

        $this->assertSame(ProviderStatus::SUCCEEDED, $this->gateway()->fetchStatus($this->reference())->status);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::STATUS && $r->hasHeader('Authorization', 'Bearer fresh'));
    }

    public function test_fetch_status_success(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::STATUS => Http::response($this->fixture('status_success')),
        ]);

        $status = $this->gateway()->fetchStatus($this->reference());

        $this->assertSame(ProviderStatus::SUCCEEDED, $status->status);
        $this->assertSame('MP261007.1234.A56789', $status->providerTransactionId);
        $this->assertSame(5000, $status->amountMinor);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::STATUS
            && $r['order_id'] === self::REF && $r['amount'] === 5000 && $r['pay_token'] === self::PAY_TOKEN);
    }

    public function test_fetch_status_pending(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::STATUS => Http::response($this->fixture('status_initiated')),
        ]);

        $this->assertSame(ProviderStatus::PENDING, $this->gateway()->fetchStatus($this->reference())->status);
    }

    public function test_fetch_status_failed(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('token')),
            self::STATUS => Http::response($this->fixture('status_failed')),
        ]);

        $status = $this->gateway()->fetchStatus($this->reference());
        $this->assertSame(ProviderStatus::FAILED, $status->status);
        $this->assertSame('FAILED', $status->failureReason);
    }

    public function test_malformed_reference_is_rejected_without_calling_orange(): void
    {
        Http::fake();
        $this->expectException(ProviderUnavailable::class);
        try {
            $this->gateway()->fetchStatus('garbage');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_timeout_is_provider_unavailable(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: timed out');
        });

        $this->expectException(ProviderUnavailable::class);
        try {
            $this->gateway()->initiate($this->request());
        } finally {
            $this->assertSame(2, $calls);
        }
    }

    private function notification(array $body, bool $json = true): Request
    {
        return $json
            ? Request::create('/webhooks/payments/orange_money', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body))
            : Request::create('/webhooks/payments/orange_money', 'POST', $body);
    }

    public function test_valid_notification(): void
    {
        $n = $this->gateway()->verifyNotification($this->notification($this->fixture('notification_success')), self::NOTIF);

        $this->assertSame(ProviderStatus::SUCCEEDED, $n->claimedStatus);
        $this->assertSame('om:MP261007.1234.A56789:SUCCESS', $n->eventId);
        $this->assertSame('[redacted]', $n->payload['notif_token']);
    }

    public function test_valid_form_encoded_notification(): void
    {
        $n = $this->gateway()->verifyNotification($this->notification($this->fixture('notification_success'), json: false), self::NOTIF);

        $this->assertSame(ProviderStatus::SUCCEEDED, $n->claimedStatus);
    }

    public function test_wrong_notif_token_is_invalid(): void
    {
        $body = ['notif_token' => 'forged'] + $this->fixture('notification_success');

        $this->expectException(InvalidNotification::class);
        $this->gateway()->verifyNotification($this->notification($body), self::NOTIF);
    }

    public function test_missing_expected_secret_is_invalid(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->gateway()->verifyNotification($this->notification($this->fixture('notification_success')), null);
    }

    public function test_replayed_notification_has_the_same_event_id(): void
    {
        $a = $this->gateway()->verifyNotification($this->notification($this->fixture('notification_success')), self::NOTIF);
        $b = $this->gateway()->verifyNotification($this->notification($this->fixture('notification_success')), self::NOTIF);

        $this->assertSame($a->eventId, $b->eventId);
    }
}
