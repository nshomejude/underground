<?php

declare(strict_types=1);

namespace Domain\Network\Policies;

use Domain\Network\Access\MemberStanding;

/**
 * Who a member is allowed to be in the network. Every networking, messaging,
 * voting and verification feature asks this policy (directly, or through the
 * App\Services\MemberAccess facade) instead of re-deriving the rules.
 */
final class NetworkAccessPolicy
{
    public function isApprovedMember(MemberStanding $member): bool
    {
        return $member->tierSlug !== null;
    }

    /** May open the network area (directory, connections, messages). */
    public function canUseNetwork(MemberStanding $member): bool
    {
        return $member->emailVerified && $this->isApprovedMember($member);
    }

    /** Appears in the directory: network access, identity verified, and not hidden. */
    public function canBeListed(MemberStanding $member): bool
    {
        return $this->canUseNetwork($member) && $member->identityVerified && $member->profileVisibility !== 'hidden';
    }

    /** May send connection / collaboration requests. */
    public function canConnect(MemberStanding $member): bool
    {
        return $this->canUseNetwork($member) && $member->identityVerified;
    }

    /** May open a motion for a vote: staff admins and members of the minimum rank. */
    public function canCreateMotion(MemberStanding $member, int $minRank = 3): bool
    {
        if ($member->isAdmin) {
            return true;
        }

        return $member->identityVerified && $member->tierRank >= $minRank;
    }

    /** May vote on a motion that requires `$minRank` (staff admins always may). */
    public function canVote(MemberStanding $member, int $minRank = 1): bool
    {
        if ($member->isAdmin) {
            return true;
        }

        return $member->identityVerified && $member->tierRank >= $minRank;
    }
}
