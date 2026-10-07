<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Application\RevenueSharing\Services\Allocator;
use DateTimeImmutable;
use Domain\Accounting\Posting\PostingRules;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Infrastructure\Payments\FakeGateway;

/** M1: one active intent per single-settlement payable; a duplicate success is a refund, never revenue. */
final class DuplicatePaymentTest extends PaymentsTestCase
{
    public function test_a_second_intent_for_the_same_invoice_returns_the_pending_one(): void
    {
        $payer = User::factory()->create();
        $first = $this->initiate($payer, ['idempotencyKey' => 'first']);
        $second = $this->initiate($payer, ['idempotencyKey' => 'second', 'msisdn' => '699000001']);

        $this->assertSame($first, $second);
        $this->assertSame(1, DB::table('payment_intents')->where('payable_type', 'dues_invoice')->where('payable_id', '42')->count());
    }

    public function test_a_new_intent_is_allowed_once_the_previous_one_failed(): void
    {
        $payer = User::factory()->create();
        $first = $this->initiate($payer, ['idempotencyKey' => 'first']);
        FakeGateway::settle('fake-'.$first, ProviderStatus::FAILED, reason: 'declined');
        $this->notify($first)->assertOk();

        $second = $this->initiate($payer, ['idempotencyKey' => 'second']);
        $this->assertNotSame($first, $second);
    }

    public function test_open_payables_like_projects_accept_concurrent_intents(): void
    {
        $over = ['purpose' => 'project_contribution', 'payableType' => 'project', 'payableId' => '7'];
        $a = $this->initiate(User::factory()->create(), $over + ['idempotencyKey' => 'pa']);
        $b = $this->initiate(User::factory()->create(), $over + ['idempotencyKey' => 'pb']);

        $this->assertNotSame($a, $b);
    }

    public function test_the_database_refuses_a_second_active_intent_for_an_invoice(): void
    {
        $id = $this->initiate(User::factory()->create(), ['idempotencyKey' => 'first']);
        $row = (array) DB::table('payment_intents')->where('id', $id)->first();

        $this->expectException(QueryException::class);
        DB::table('payment_intents')->insert(['id' => '01J0000000000000000000DUPE', 'idempotency_key' => 'raw-dupe', 'status' => 'pending'] + $row);
    }

    public function test_a_duplicate_success_is_flagged_for_refund_and_booked_to_suspense_not_revenue(): void
    {
        $payer = User::factory()->create();
        $first = $this->initiate($payer, ['idempotencyKey' => 'first']);
        FakeGateway::settle('fake-'.$first, ProviderStatus::SUCCEEDED);
        $this->notify($first)->assertOk();

        // The first payment settled the invoice; a second intent for it still collects money.
        $second = $this->initiate($payer, ['idempotencyKey' => 'second']);
        $this->assertNotSame($first, $second);
        FakeGateway::settle('fake-'.$second, ProviderStatus::SUCCEEDED);
        $this->notify($second, ["event_id" => "evt-2"])->assertOk();

        $this->assertSame('succeeded', $this->intentRow($second)->status);
        $this->assertSame($first, $this->intentRow($second)->duplicate_of);
        $exception = DB::table('reconciliation_exceptions')->where('intent_id', $second)->first();
        $this->assertSame('duplicate_settlement', $exception->kind);
        $this->assertTrue(json_decode((string) $exception->details, true)['refund_due']);

        $events = $this->recordedEvents('payments.payment.succeeded.v1');
        $this->assertCount(2, $events);
        $this->assertArrayNotHasKey('duplicate_of', $events[0]['payload']);
        $this->assertSame($first, $events[1]['payload']['duplicate_of']);

        // Revenue share: nothing is allocated (or reversed) for the duplicate.
        $allocator = $this->app->make(Allocator::class);
        $allocator->allocate('evt-dup', $events[1]['payload'], new DateTimeImmutable);
        $allocator->reverse('evt-dup-refund', $events[1]['payload'] + ['refunded_amount_minor' => 5000], new DateTimeImmutable);
        $this->assertSame(0, DB::table('revenue_allocations')->where('intent_id', $second)->count());

        // Ledger: cash in against suspense (a refund liability); the refund clears suspense, not the refunds account.
        $rules = $this->app->make(PostingRules::class);
        $in = $rules->draftFor('payments.payment.succeeded.v1', $events[1]['payload'], new DateTimeImmutable);
        $this->assertContains('payments_suspense', array_map(fn ($l) => $l->account, array_filter($in->lines, fn ($l) => $l->creditMinor > 0)));
        $out = $rules->draftFor('payments.payment.refunded.v1', $events[1]['payload'] + ['refunded_amount_minor' => 5000, 'refunded_at' => '2026-10-07T10:00:00Z'], new DateTimeImmutable);
        $debits = array_map(fn ($l) => $l->account, array_filter($out->lines, fn ($l) => $l->debitMinor > 0));
        $this->assertSame(['payments_suspense'], array_values($debits));
    }
}
