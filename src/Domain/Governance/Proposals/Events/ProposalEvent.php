<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals\Events;

use Shared\Events\BaseDomainEvent;

/**
 * Versioned proposal events. Payloads are additive-only within a version; `member_id` is the proposal
 * author (or the comment author for moderation), used for webhook ownership filtering.
 *
 *   governance.proposal.submitted.v1         proposal_id, member_id
 *   governance.proposal.supported.v1         proposal_id, member_id (author), supporter_id, supporters_count
 *   governance.proposal.review_requested.v1  proposal_id, member_id, supporters_count
 *   governance.proposal.reviewed.v1          proposal_id, member_id, decision, status, reviewer_id, reason
 *   governance.proposal.promoted.v1          proposal_id, motion_id, member_id
 *   governance.proposal.comment_hidden.v1    proposal_id, comment_id, member_id, moderator_id, reason
 */
final class ProposalEvent extends BaseDomainEvent
{
    public const SUBMITTED = 'governance.proposal.submitted.v1';

    public const SUPPORTED = 'governance.proposal.supported.v1';

    public const REVIEW_REQUESTED = 'governance.proposal.review_requested.v1';

    public const REVIEWED = 'governance.proposal.reviewed.v1';

    public const PROMOTED = 'governance.proposal.promoted.v1';

    public const COMMENT_HIDDEN = 'governance.proposal.comment_hidden.v1';

    /** @param array<string, mixed> $payload */
    private function __construct(private readonly string $eventType, int $proposalId, ?int $actorId, array $payload)
    {
        parent::__construct((string) $proposalId, $actorId === null ? null : (string) $actorId, ['proposal_id' => (string) $proposalId] + $payload);
    }

    public static function submitted(int $proposalId, int $authorId): self
    {
        return new self(self::SUBMITTED, $proposalId, $authorId, ['member_id' => $authorId]);
    }

    public static function supported(int $proposalId, int $authorId, int $supporterId, int $count): self
    {
        return new self(self::SUPPORTED, $proposalId, $supporterId, ['member_id' => $authorId, 'supporter_id' => $supporterId, 'supporters_count' => $count]);
    }

    public static function reviewRequested(int $proposalId, int $authorId, int $count): self
    {
        return new self(self::REVIEW_REQUESTED, $proposalId, null, ['member_id' => $authorId, 'supporters_count' => $count]);
    }

    public static function reviewed(int $proposalId, int $authorId, int $reviewerId, string $decision, string $status, ?string $reason): self
    {
        return new self(self::REVIEWED, $proposalId, $reviewerId, [
            'member_id' => $authorId, 'decision' => $decision, 'status' => $status, 'reviewer_id' => $reviewerId, 'reason' => $reason,
        ]);
    }

    public static function promoted(int $proposalId, int $motionId, int $authorId, int $actorId): self
    {
        return new self(self::PROMOTED, $proposalId, $actorId, ['motion_id' => (string) $motionId, 'member_id' => $authorId]);
    }

    public static function commentHidden(int $proposalId, int $commentId, int $commentAuthorId, int $moderatorId, ?string $reason): self
    {
        return new self(self::COMMENT_HIDDEN, $proposalId, $moderatorId, [
            'comment_id' => (string) $commentId, 'member_id' => $commentAuthorId, 'moderator_id' => $moderatorId, 'reason' => $reason,
        ]);
    }

    public function type(): string
    {
        return $this->eventType;
    }

    public function aggregateType(): string
    {
        return 'proposal';
    }
}
