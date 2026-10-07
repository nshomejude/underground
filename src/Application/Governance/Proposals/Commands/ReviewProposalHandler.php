<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\Events\ProposalEvent;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Domain\Governance\Proposals\ReviewDecision;
use Shared\Outbox\Outbox;

final readonly class ReviewProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private Outbox $outbox,
    ) {}

    public function __invoke(ReviewProposal $command): void
    {
        $admin = $this->store->admin($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $admin);

        $decision = ReviewDecision::tryFrom($command->decision)
            ?? throw ProposalRuleViolation::invalid('Choose a decision: '.implode(', ', ReviewDecision::values()).'.');

        $reason = $command->reason === null || trim($command->reason) === '' ? null : mb_substr(trim($command->reason), 0, 2000);
        $status = $record->toDomain()->review($decision, $reason);

        $record->forceFill([
            'status' => $status->value,
            'reviewer_id' => $admin->id,
            'review_note' => $reason ?? $record->review_note,
            'reviewed_at' => now(),
        ])->save();

        $this->store->log((int) $record->id, 'reviewed:'.$decision->value, (int) $admin->id, $reason);
        $this->outbox->record(ProposalEvent::reviewed((int) $record->id, (int) $record->author_id, (int) $admin->id, $decision->value, $status->value, $reason));
    }
}
