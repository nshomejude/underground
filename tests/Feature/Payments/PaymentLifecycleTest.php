<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Application\Payments\Commands\RecordManualPayment;
use Application\Payments\Commands\RecordRefund;
use Domain\Payments\Gateway\InitiationResult;
use Domain\Payments\Gateway\PaymentGateway;
use Domain\Payments\Gateway\PaymentRequest;
use Domain\Payments\Gateway\ProviderNotification;
use Domain\Payments\Gateway\ProviderStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Infrastructure\Payments\FakeGateway;
use RuntimeException;
use Shared\Bus\CommandBus;

final class PaymentLifecycleTest extends PaymentsTestCase
{
    public function test_initiating_opens_a_processing_intent_on_the_channel_of_the_number(): void
    {
        $payer = User::factory()->create();
        $id = $this->initiate($payer);

        $row = $this->intentRow($id);
        $this->assertSame('processing', $row->status);
        $this->assertSame('mtn_momo', $row->channel);
        $this->assertSame('fake', $row->provider);
        $this->assertSame('fake-'.$id, $row->provider_reference);
        $this->assertSame('+237 6** *** 456', $row->msisdn_masked);
        $this->assertStringNotContainsString('677123456', json_encode($row));
        $this->assertSame(['pending', 'processing'], DB::table('payment_status_history')->where('intent_id', $id)->orderBy('id')->pluck('to_status')->all());
        $this->assertSame(1, DB::table('payment_attempts')->where('intent_id', $id)->where('operation', 'initiate')->count());

        $events = $this->recordedEvents('payments.payment.initiated.v1');
        $this->assertCount(1, $events);
        $this->assertSame([
            'intent_id' => $id, 'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => '42',
            'member_id' => $payer->id, 'amount_minor' => 5000, 'currency' => 'XAF', 'channel' => 'mtn_momo', 'provider' => 'fake',
        ], $events[0]['payload']);
    }

    public function test_orange_numbers_resolve_to_orange_and_an_explicit_channel_wins(): void
    {
        $payer = User::factory()->create();

        $orange = $this->initiate($payer, ['msisdn' => '+237 699 00 00 00', 'idempotencyKey' => 'o', 'payableId' => '1']);
        $explicit = $this->initiate($payer, ['msisdn' => '699000000', 'channel' => 'mtn_momo', 'idempotencyKey' => 'e', 'payableId' => '2']);

        $this->assertSame('orange_money', $this->intentRow($orange)->channel);
        $this->assertSame('mtn_momo', $this->intentRow($explicit)->channel);
    }

    public function test_the_same_idempotency_key_returns_the_same_intent(): void
    {
        $payer = User::factory()->create();

        $this->assertSame($this->initiate($payer), $this->initiate($payer));
        $this->assertSame(1, DB::table('payment_intents')->count());
        $this->assertCount(1, $this->recordedEvents('payments.payment.initiated.v1'));
    }

    public function test_reusing_a_key_for_different_terms_is_a_conflict(): void
    {
        $payer = User::factory()->create();
        $this->initiate($payer);

        try {
            $this->initiate($payer, ['amountMinor' => 9000]);
            $this->fail('Expected a conflict.');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }
    }

    public function test_an_unknown_operator_prefix_needs_an_explicit_channel(): void
    {
        $this->expectException(RuleViolation::class);
        $this->initiate(User::factory()->create(), ['msisdn' => '622000000']);
    }

    public function test_a_member_cannot_start_a_payment_for_someone_else(): void
    {
        $payer = User::factory()->create();
        $other = User::factory()->create();

        $this->expectException(RuleViolation::class);
        $this->initiate($other, ['payerUserId' => $payer->id]);
    }

    public function test_a_provider_error_fails_the_intent_and_keeps_the_attempt(): void
    {
        config(['payments.drivers.boom' => ExplodingGateway::class, 'payments.default' => 'boom']);
        $id = $this->initiate(User::factory()->create());

        $this->assertSame('failed', $this->intentRow($id)->status);
        $this->assertSame(0, (int) DB::table('payment_attempts')->where('intent_id', $id)->value('success'));
        $this->assertCount(1, $this->recordedEvents('payments.payment.failed.v1'));
    }

    public function test_an_authenticated_callback_credits_only_after_the_provider_confirms(): void
    {
        $payer = User::factory()->create();
        $id = $this->initiate($payer);

        // The callback claims success, but the provider still says pending: nothing is credited.
        $this->notify($id)->assertOk();
        $this->assertSame('processing', $this->intentRow($id)->status);

        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);
        $this->notify($id, ['event_id' => 'evt-2'])->assertOk();

        $row = $this->intentRow($id);
        $this->assertSame('succeeded', $row->status);
        $this->assertNotNull($row->succeeded_at);
        $events = $this->recordedEvents('payments.payment.succeeded.v1');
        $this->assertCount(1, $events);
        $this->assertSame($row->provider_transaction_id, $events[0]['payload']['provider_transaction_id']);
        $this->assertSame($payer->id, $events[0]['payload']['member_id']);
        $this->assertArrayHasKey('succeeded_at', $events[0]['payload']);
    }

    public function test_duplicate_callbacks_are_stored_once_and_credit_once(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);

        $this->notify($id)->assertOk();
        $this->notify($id)->assertOk();
        $this->notify($id, ['event_id' => 'evt-other'])->assertOk();

        $this->assertSame(2, DB::table('payment_webhook_receipts')->where('intent_id', $id)->count());
        $this->assertCount(1, $this->recordedEvents('payments.payment.succeeded.v1'));
    }

    public function test_a_tampered_url_or_secret_is_rejected(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);

        $this->notify($id, signature: str_repeat('a', 64))->assertNotFound();
        $this->notify($id, secret: 'wrong')->assertUnauthorized();
        $this->post("/webhooks/payments/mtn_momo/{$id}/".str_repeat('b', 64))->assertNotFound();

        $this->assertSame('processing', $this->intentRow($id)->status);
        $this->assertSame(0, DB::table('payment_webhook_receipts')->where('signature_valid', true)->count());
    }

    public function test_prompts_to_one_number_are_rate_limited_across_payers_and_purposes(): void
    {
        config(['payments.msisdn_limits' => ['per_10_minutes' => 3, 'per_day' => 5]]);
        $start = fn (int $i) => $this->initiate(User::factory()->create(), ['idempotencyKey' => "k-{$i}", 'payableId' => (string) $i, 'msisdn' => '+237 677 123 456']);

        foreach (range(1, 3) as $i) {
            $start($i);
        }
        try {
            $start(4);
            $this->fail('A 4th prompt within 10 minutes must be refused.');
        } catch (RuleViolation $e) {
            $this->assertSame(429, $e->status());
        }
        $this->assertSame(3, DB::table('payment_intents')->count());

        // Another number is unaffected; the daily cap applies after the window.
        $this->initiate(User::factory()->create(), ['idempotencyKey' => 'other', 'msisdn' => '699000001']);
        $this->travel(11)->minutes();
        $start(5);
        $start(6);
        try {
            $start(7);
            $this->fail('The daily cap must hold.');
        } catch (RuleViolation $e) {
            $this->assertSame(429, $e->status());
        }
    }

    public function test_invalid_deliveries_are_capped_per_intent_and_hour_and_pruned(): void
    {
        $id = $this->initiate(User::factory()->create());

        foreach (range(1, 5) as $i) {
            $this->notify($id, ['event_id' => "evt-{$i}"], secret: 'wrong')->assertUnauthorized();
        }
        $this->assertSame(1, DB::table('payment_webhook_receipts')->where('signature_valid', false)->count());

        $this->travel(61)->minutes();
        $this->notify($id, secret: 'wrong')->assertUnauthorized();
        $this->assertSame(2, DB::table('payment_webhook_receipts')->where('signature_valid', false)->count());

        $this->travel((int) config('payments.invalid_receipt_retention_days', 30) + 1)->days();
        $this->artisan('payments:expire')->assertSuccessful();
        $this->assertSame(0, DB::table('payment_webhook_receipts')->where('signature_valid', false)->count());
    }

    public function test_the_callback_route_needs_no_csrf_token_or_session(): void
    {
        $id = $this->initiate(User::factory()->create());
        auth()->logout();
        FakeGateway::settle('fake-'.$id, ProviderStatus::FAILED, reason: 'payer declined');

        $this->notify($id)->assertOk();

        $this->assertSame('failed', $this->intentRow($id)->status);
        $this->assertSame('payer declined', $this->recordedEvents('payments.payment.failed.v1')[0]['payload']['reason']);
    }

    public function test_an_amount_mismatch_goes_to_reconciliation_instead_of_crediting(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED, amountMinor: 100);

        $this->notify($id)->assertOk();

        $this->assertSame('processing', $this->intentRow($id)->status);
        $this->assertSame('amount_mismatch', DB::table('reconciliation_exceptions')->where('intent_id', $id)->value('kind'));
    }

    public function test_a_success_without_a_provider_amount_is_not_credited(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);
        // Simulate MTN omitting amount/currency in its status body.
        $key = 'payments:fake:fake-'.$id;
        \Illuminate\Support\Facades\Cache::put($key, ['amount' => null, 'currency' => null] + \Illuminate\Support\Facades\Cache::get($key), now()->addDay());

        $this->notify($id)->assertOk();

        $this->assertSame('processing', $this->intentRow($id)->status);
        $this->assertSame('amount_mismatch', DB::table('reconciliation_exceptions')->where('intent_id', $id)->value('kind'));
    }

    public function test_stale_intents_expire_and_late_successes_are_flagged(): void
    {
        $id = $this->initiate(User::factory()->create());

        $this->travel(31)->minutes();
        $this->artisan('payments:expire')->assertSuccessful();

        $this->assertSame('expired', $this->intentRow($id)->status);
        $this->assertSame('expired', $this->recordedEvents('payments.payment.failed.v1')[0]['payload']['reason']);

        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);
        $this->notify($id)->assertOk();

        $this->assertSame('expired', $this->intentRow($id)->status);
        $this->assertSame('late_success', DB::table('reconciliation_exceptions')->where('intent_id', $id)->value('kind'));
    }

    public function test_reconcile_requeries_open_intents_whose_callback_never_came(): void
    {
        $old = $this->initiate(User::factory()->create(), ['idempotencyKey' => 'old', 'payableId' => '1']);
        $this->travel(11)->minutes();
        $recent = $this->initiate(User::factory()->create(), ['idempotencyKey' => 'recent', 'payableId' => '2']);
        FakeGateway::settle('fake-'.$old, ProviderStatus::SUCCEEDED);
        FakeGateway::settle('fake-'.$recent, ProviderStatus::SUCCEEDED);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame('succeeded', $this->intentRow($old)->status);
        $this->assertSame('processing', $this->intentRow($recent)->status);
    }

    public function test_finance_records_a_manual_payment_with_evidence(): void
    {
        $finance = $this->finance();
        $this->actingAs($finance);

        $id = $this->app->make(CommandBus::class)->dispatch(new RecordManualPayment(
            $finance->id, 'dues', 'dues_invoice', '9', null, 25000, 'XAF', 'bank_transfer', 'Paid at Afriland', 'payments/manual/x.pdf', 'AFB-1',
        ));

        $row = $this->intentRow($id);
        $this->assertSame('succeeded', $row->status);
        $this->assertSame('manual', $row->channel);
        $this->assertSame((int) $finance->id, (int) $row->recorded_by);
        $this->assertCount(1, $this->recordedEvents('payments.payment.initiated.v1'));
        $succeeded = $this->recordedEvents('payments.payment.succeeded.v1');
        $this->assertSame('AFB-1', $succeeded[0]['payload']['provider_transaction_id']);
        $this->assertSame((string) $finance->id, $succeeded[0]['actor_id']);
    }

    public function test_an_admin_without_the_finance_flag_cannot_record_money(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_finance' => false])->fresh();

        $this->expectException(RuleViolation::class);
        $this->app->make(CommandBus::class)->dispatch(new RecordManualPayment(
            $admin->id, 'dues', 'dues_invoice', '9', null, 25000, 'XAF', 'cash', 'x', 'p.pdf',
        ));
    }

    public function test_finance_records_a_refund_of_a_succeeded_payment(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);
        $this->notify($id)->assertOk();
        $finance = $this->finance();

        $this->app->make(CommandBus::class)->dispatch(new RecordRefund($id, $finance->id, 2000, 'Overpaid'));

        $this->assertSame('refunded', $this->intentRow($id)->status);
        $refund = $this->recordedEvents('payments.payment.refunded.v1')[0]['payload'];
        $this->assertSame(2000, $refund['refunded_amount_minor']);
        $this->assertArrayHasKey('refunded_at', $refund);
    }
}

final class ExplodingGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'boom';
    }

    public function initiate(PaymentRequest $request): InitiationResult
    {
        throw new RuntimeException('provider down');
    }

    public function fetchStatus(string $providerReference): ProviderStatus
    {
        throw new RuntimeException('provider down');
    }

    public function verifyNotification(Request $request, ?string $expectedSecret): ProviderNotification
    {
        throw new RuntimeException('provider down');
    }
}
