<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Infrastructure\Governance\Proposals\Models\ProposalCommentRecord;

final readonly class CommentOnProposalHandler
{
    public function __construct(private ProposalStore $store) {}

    public function __invoke(CommentOnProposal $command): int
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);

        if (! $record->toDomain()->acceptsComments()) {
            throw ProposalRuleViolation::conflict('Comments open once the proposal is submitted.', 'proposal-comments-closed');
        }

        $this->store->assertGoodStanding($actor, 'comment on proposals');

        $body = trim($command->body);
        if ($body === '' || mb_strlen($body) > 2000) {
            throw ProposalRuleViolation::invalid('A comment needs 1 to 2000 characters.', 'proposal-comment-invalid');
        }

        $parentId = null;
        if ($command->parentId !== null) {
            $parent = ProposalCommentRecord::query()->where('proposal_id', $record->id)->find($command->parentId);

            if ($parent === null) {
                throw ProposalRuleViolation::notFound('Comment');
            }

            // Replies to replies attach to the thread's root, keeping one level of nesting.
            $parentId = (int) ($parent->parent_id ?? $parent->id);
        }

        $comment = ProposalCommentRecord::query()->create([
            'proposal_id' => $record->id, 'user_id' => $actor->id, 'parent_id' => $parentId, 'body' => $body,
        ]);

        return (int) $comment->id;
    }
}
