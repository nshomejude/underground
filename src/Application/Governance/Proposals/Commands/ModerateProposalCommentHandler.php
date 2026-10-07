<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\Events\ProposalEvent;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Infrastructure\Governance\Proposals\Models\ProposalCommentRecord;
use Shared\Outbox\Outbox;

final readonly class ModerateProposalCommentHandler
{
    public function __construct(
        private ProposalStore $store,
        private Outbox $outbox,
    ) {}

    public function __invoke(ModerateProposalComment $command): void
    {
        $admin = $this->store->admin($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $admin);

        $comment = ProposalCommentRecord::query()->where('proposal_id', $record->id)->lockForUpdate()->find($command->commentId);
        if ($comment === null) {
            throw ProposalRuleViolation::notFound('Comment');
        }

        $reason = $command->reason === null || trim($command->reason) === '' ? null : mb_substr(trim($command->reason), 0, 300);

        if ($command->hide) {
            if ($reason === null) {
                throw ProposalRuleViolation::invalid('Give a reason for hiding this comment.', 'proposal-moderation-reason');
            }

            $comment->forceFill(['hidden_at' => now(), 'hidden_by' => $admin->id, 'hidden_reason' => $reason])->save();
            $this->store->log((int) $record->id, 'comment_hidden', (int) $admin->id, "Comment #{$comment->id}: {$reason}");
            $this->outbox->record(ProposalEvent::commentHidden((int) $record->id, (int) $comment->id, (int) $comment->user_id, (int) $admin->id, $reason));

            return;
        }

        $comment->forceFill(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null])->save();
        $this->store->log((int) $record->id, 'comment_restored', (int) $admin->id, "Comment #{$comment->id}");
    }
}
