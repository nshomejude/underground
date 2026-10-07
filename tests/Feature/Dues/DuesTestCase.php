<?php

declare(strict_types=1);

namespace Tests\Feature\Dues;

use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;
use Tests\Feature\Network\NetworkTestCase;
use Tests\Support\CapturesOutboxEvents;
use Tests\Support\FakesInitiatePayment;

abstract class DuesTestCase extends NetworkTestCase
{
    use CapturesOutboxEvents;
    use FakesInitiatePayment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeInitiatePayment();
    }

    protected function schedule(string $tier = 'micro-small-enterprise', int $year = 2026, int $amount = 50_000, string $due = '2026-03-31', int $grace = 30): DuesScheduleRecord
    {
        return DuesScheduleRecord::query()->create([
            'tier_slug' => $tier, 'year' => $year, 'amount_minor' => $amount, 'currency' => 'XAF',
            'due_date' => $due, 'grace_days' => $grace,
        ]);
    }

    /** What the Payments context publishes when a payment settles (or fails). */
    protected function publishPayment(string $outcome, string $purpose, string $payableType, int|string $payableId, string $intentId, int $amount, ?int $memberId = null, string $currency = 'XAF', ?string $uuid = null): void
    {
        $payload = [
            'intent_id' => $intentId, 'purpose' => $purpose, 'payable_type' => $payableType, 'payable_id' => (string) $payableId,
            'member_id' => $memberId, 'amount_minor' => $amount, 'currency' => $currency, 'channel' => 'mtn_momo', 'provider' => 'mtn_momo',
        ] + ($outcome === 'succeeded'
            ? ['provider_transaction_id' => 'TX-'.$intentId, 'succeeded_at' => '2026-02-01T10:00:00+00:00']
            : ['reason' => 'declined']);

        Event::dispatch(new OutboxEventPublished(new StoredEvent(
            $uuid ?? (string) Str::uuid(), 'payments.payment.'.$outcome.'.v1', 1, 'payment_intent', $intentId, null, $payload, new DateTimeImmutable,
        )));
    }
}
