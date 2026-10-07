<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals;

/** draft -> submitted -> under_review -> (rejected | needs_changes | accepted_for_vote) -> promoted. */
enum ProposalStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case NeedsChanges = 'needs_changes';
    case Rejected = 'rejected';
    case AcceptedForVote = 'accepted_for_vote';
    case Promoted = 'promoted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Gathering support',
            self::UnderReview => 'Under review',
            self::NeedsChanges => 'Needs changes',
            self::Rejected => 'Rejected',
            self::AcceptedForVote => 'Accepted for vote',
            self::Promoted => 'Put to the vote',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
