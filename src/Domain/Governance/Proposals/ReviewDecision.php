<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals;

/** What the secretariat decides about a proposal. Reject and needs-changes must give a reason. */
enum ReviewDecision: string
{
    case StartReview = 'start_review';
    case NeedsChanges = 'needs_changes';
    case Reject = 'reject';
    case Accept = 'accept';

    public function resultingStatus(): ProposalStatus
    {
        return match ($this) {
            self::StartReview => ProposalStatus::UnderReview,
            self::NeedsChanges => ProposalStatus::NeedsChanges,
            self::Reject => ProposalStatus::Rejected,
            self::Accept => ProposalStatus::AcceptedForVote,
        };
    }

    public function requiresReason(): bool
    {
        return $this === self::NeedsChanges || $this === self::Reject;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $d) => $d->value, self::cases());
    }
}
