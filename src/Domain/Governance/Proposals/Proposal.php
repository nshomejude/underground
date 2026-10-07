<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals;

/**
 * The proposal aggregate's state and its rules. Pure: no database and no clock. Persistence loads a
 * snapshot, asks these methods what is allowed, and stores the resulting state.
 */
final readonly class Proposal
{
    public function __construct(
        public int $id,
        public int $authorId,
        public ProposalStatus $status,
        public int $supportersCount = 0,
        public ?int $motionId = null,
    ) {}

    /** Drafts are private to their author and staff; everything else is visible to members. */
    public function isVisibleTo(int $viewerId, bool $isAdmin): bool
    {
        return $isAdmin || $viewerId === $this->authorId || $this->status !== ProposalStatus::Draft;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [ProposalStatus::Draft, ProposalStatus::NeedsChanges], true);
    }

    public function assertCanEdit(int $actorId): void
    {
        if ($actorId !== $this->authorId) {
            throw ProposalRuleViolation::forbidden('Only the author can edit this proposal.');
        }

        if (! $this->isEditable()) {
            throw ProposalRuleViolation::conflict('This proposal can no longer be edited.', 'proposal-not-editable');
        }
    }

    /** A draft, or a proposal sent back for changes, goes (back) to the membership for support. */
    public function assertCanSubmit(int $actorId): void
    {
        $this->assertCanEdit($actorId);
    }

    public function acceptsSupport(): bool
    {
        return in_array($this->status, [ProposalStatus::Submitted, ProposalStatus::UnderReview], true);
    }

    public function assertCanSupport(int $actorId): void
    {
        if ($actorId === $this->authorId) {
            throw ProposalRuleViolation::conflict('You cannot co-sign your own proposal.', 'proposal-own-support');
        }

        if (! $this->acceptsSupport()) {
            throw ProposalRuleViolation::conflict('This proposal is not gathering support.', 'proposal-not-open-for-support');
        }
    }

    /** Reaching the threshold sends a proposal that is still gathering support to the secretariat. */
    public function shouldMoveToReview(int $supporters, int $threshold): bool
    {
        return $this->status === ProposalStatus::Submitted && $supporters >= max(1, $threshold);
    }

    public function acceptsComments(): bool
    {
        return $this->status !== ProposalStatus::Draft;
    }

    public function review(ReviewDecision $decision, ?string $reason): ProposalStatus
    {
        if (! in_array($this->status, [ProposalStatus::Submitted, ProposalStatus::UnderReview], true)) {
            throw ProposalRuleViolation::conflict('Only a proposal awaiting review can be reviewed.', 'proposal-not-reviewable');
        }

        if ($decision === ReviewDecision::StartReview && $this->status === ProposalStatus::UnderReview) {
            throw ProposalRuleViolation::conflict('This proposal is already under review.', 'proposal-not-reviewable');
        }

        if ($decision->requiresReason() && trim((string) $reason) === '') {
            throw ProposalRuleViolation::invalid('Give the member a reason for this decision.', 'proposal-review-reason');
        }

        return $decision->resultingStatus();
    }

    public function assertCanPromote(): void
    {
        if ($this->status !== ProposalStatus::AcceptedForVote || $this->motionId !== null) {
            throw ProposalRuleViolation::conflict('Only a proposal accepted for vote can be put to the vote.', 'proposal-not-promotable');
        }
    }
}
