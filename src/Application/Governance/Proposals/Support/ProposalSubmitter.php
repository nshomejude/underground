<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Support;

use Domain\Governance\Proposals\Events\ProposalEvent;
use Domain\Governance\Proposals\ProposalStatus;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Shared\Outbox\Outbox;

/** The shared state changes: submitting to the membership, and the automatic move to review at the threshold. */
final readonly class ProposalSubmitter
{
    public function __construct(
        private ProposalStore $store,
        private Outbox $outbox,
    ) {}

    public function submit(ProposalRecord $record, int $actorId): void
    {
        $record->toDomain()->assertCanSubmit($actorId);

        $record->forceFill(['status' => ProposalStatus::Submitted->value, 'submitted_at' => now()])->save();
        $this->store->log((int) $record->id, 'submitted', $actorId);
        $this->outbox->record(ProposalEvent::submitted((int) $record->id, (int) $record->author_id));

        $this->moveToReviewIfDue($record);
    }

    public function moveToReviewIfDue(ProposalRecord $record): void
    {
        if (! $record->toDomain()->shouldMoveToReview((int) $record->supporters_count, $this->store->supportThreshold())) {
            return;
        }

        $record->forceFill(['status' => ProposalStatus::UnderReview->value])->save();
        $this->store->log((int) $record->id, 'review_requested', null, "Reached {$record->supporters_count} supporters.");
        $this->outbox->record(ProposalEvent::reviewRequested((int) $record->id, (int) $record->author_id, (int) $record->supporters_count));
    }
}
