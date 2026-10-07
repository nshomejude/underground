<?php

declare(strict_types=1);

namespace Domain\Governance\Policies;

use Domain\Governance\ValueObjects\MemberStanding;

/**
 * Who may vote and who may open motions. Tier ranks (config network.tier_ranks): institutional/honorary 3,
 * standard company/cooperative 2, micro/startup 1, non-member 0. `App\Services\MemberAccess` delegates here.
 */
final class VotingPolicy
{
    public function __construct(private readonly int $motionCreatorMinRank = 3) {}

    /** May open a motion for a vote: staff admins, or identity-verified members of the minimum rank. */
    public function canCreateMotion(MemberStanding $member): bool
    {
        if ($member->isAdmin) {
            return true;
        }

        return $member->identityVerified && $member->tierRank >= $this->motionCreatorMinRank;
    }

    /** May vote on a motion that requires `$minRank` (staff admins always may). */
    public function canVote(MemberStanding $member, int $minRank = 1): bool
    {
        if ($member->isAdmin) {
            return true;
        }

        return $member->identityVerified && $member->tierRank >= $minRank;
    }

    /** Eligible on a given motion: network access on top of the rank rule. */
    public function canVoteOnMotion(MemberStanding $member, int $minRank): bool
    {
        return $member->networkAccess && $this->canVote($member, $minRank);
    }
}
