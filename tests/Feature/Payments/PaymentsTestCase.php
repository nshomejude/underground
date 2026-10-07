<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Application\Payments\Commands\InitiatePayment;
use Application\Payments\Support\PaymentSecrets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Infrastructure\Payments\FakeGateway;
use Shared\Bus\CommandBus;
use Tests\Support\CapturesOutboxEvents;
use Tests\TestCase;

abstract class PaymentsTestCase extends TestCase
{
    use CapturesOutboxEvents;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.default' => 'fake', 'payments.channels' => ['mtn_momo' => null, 'orange_money' => null]]);
        $this->captureOutbox();
    }

    protected function finance(): User
    {
        return User::factory()->create(['is_admin' => true, 'is_finance' => true])->fresh();
    }

    /** Starts a payment as $payer (actingAs) and returns the intent id. */
    protected function initiate(User $payer, array $overrides = []): string
    {
        $this->actingAs($payer);

        return $this->app->make(CommandBus::class)->dispatch(new InitiatePayment(...array_merge([
            'purpose' => 'dues',
            'payableType' => 'dues_invoice',
            'payableId' => '42',
            'payerUserId' => $payer->id,
            'amountMinor' => 5000,
            'currency' => 'XAF',
            'channel' => null,
            'msisdn' => '677123456',
            'idempotencyKey' => 'dues-42-'.$payer->id,
            'description' => 'Dues 2026',
        ], $overrides)));
    }

    protected function intentRow(string $id): object
    {
        return DB::table('payment_intents')->where('id', $id)->first();
    }

    protected function notify(string $id, array $body = [], ?string $secret = null, ?string $signature = null): TestResponse
    {
        $row = $this->intentRow($id);
        $signature ??= $this->app->make(PaymentSecrets::class)->signature($row->provider, $id);

        return $this->postJson("/webhooks/payments/{$row->provider}/{$id}/{$signature}", $body + [
            'reference' => $row->provider_reference, 'status' => 'succeeded', 'event_id' => 'evt-1',
        ], ['X-Fake-Secret' => $secret ?? (string) FakeGateway::secretFor((string) $row->provider_reference)]);
    }
}
