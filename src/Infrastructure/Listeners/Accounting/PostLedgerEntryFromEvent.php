<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Accounting;

use Application\Accounting\Services\Documents;
use Application\Accounting\Services\Ledger;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Posting\PostingRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * Automatic posting: payments, dues, plan subscriptions and project events
 * become ledger entries (and invoices/receipts). Idempotent twice over: once per
 * event uuid (processed_events) and once per business source (unique
 * source_type+source_id), so a re-emitted event never posts twice.
 * Uses the event payload only.
 */
final class PostLedgerEntryFromEvent implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(
        private readonly PostingRules $rules,
        private readonly Ledger $ledger,
        private readonly Documents $documents,
    ) {}

    public function shouldQueue(OutboxEventPublished $published): bool
    {
        return $this->rules->handles($published->event->type());
    }

    public function handle(OutboxEventPublished $published): void
    {
        if (! $this->rules->handles($published->event->type())) {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $draft = $this->rules->draftFor($event->type(), $event->payload(), $event->occurredAt());
            if ($draft === null) {
                return;
            }

            $existing = DB::table('ledger_entries')->where('source_type', $draft->sourceType)->where('source_id', $draft->sourceId)->value('id');
            $entryId = $existing !== null ? (int) $existing : $this->ledger->post($this->intoOpenPeriod($draft), $event->uuid());

            if ($kind = $this->rules->documentFor($event->type())) {
                $member = $event->payload()['member_id'] ?? null;
                $this->documents->issue(
                    $kind, $draft->sourceType, $draft->sourceId, $entryId, $member === null ? null : (int) $member,
                    $draft->totalDebit(), $draft->currency, $draft->description, $draft->date,
                );
            }
        });
    }

    /** An event dated in a closed period is booked on today's date (the books of a closed period never change). */
    private function intoOpenPeriod(EntryDraft $draft): EntryDraft
    {
        if ($this->ledger->isOpen($draft->date)) {
            return $draft;
        }

        return new EntryDraft(
            $draft->journal, now()->startOfDay()->toDateTimeImmutable(),
            $draft->description.' (date d\'origine '.$draft->date->format('Y-m-d').', période close)',
            $draft->lines, $draft->currency, $draft->sourceType, $draft->sourceId, $draft->reference,
        );
    }
}
