<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Domain\Network\Policies\NetworkAccessPolicy;
use Infrastructure\Persistence\Eloquent\Network\EloquentMemberStandingReader;

/**
 * Thin facade over the Network domain's NetworkAccessPolicy for callers that
 * still hold a User (middleware, messaging, voting, verification). The rules
 * live in the policy; this class only reads the member's standing and asks it.
 */
final class MemberAccess
{
    public function __construct(
        private readonly EloquentMemberStandingReader $standings,
        private readonly NetworkAccessPolicy $policy,
    ) {}

    /** The user's membership tier slug (null unless they hold an approved membership). */
    public function tierSlug(User $user): ?string
    {
        return $this->standings->tierSlugOf($user);
    }

    /** 0 = not a member; 1..3 = corporate affiliate .. sovereign partner. */
    public function tierRank(User $user): int
    {
        $slug = $this->tierSlug($user);

        return $slug === null ? 0 : (int) config('network.tier_ranks.'.$slug, 1);
    }

    public function isApprovedMember(User $user): bool
    {
        return $this->tierSlug($user) !== null;
    }

    public function isIdentityVerified(User $user): bool
    {
        return $user->isIdentityVerified();
    }

    /** May open the network area (directory, connections, messages). */
    public function canUseNetwork(User $user): bool
    {
        return $this->policy->canUseNetwork($this->standings->standingOf($user));
    }

    /** Appears in the directory: network access, identity verified, and not hidden. */
    public function canBeListed(User $user): bool
    {
        return $this->policy->canBeListed($this->standings->standingOf($user));
    }

    /** May send connection / collaboration requests. */
    public function canConnect(User $user): bool
    {
        return $this->policy->canConnect($this->standings->standingOf($user));
    }

    /** May open a motion for a vote: staff admins and members of the minimum rank. */
    public function canCreateMotion(User $user): bool
    {
        return $this->policy->canCreateMotion(
            $this->standings->standingOf($user),
            (int) config('network.motion_creator_min_rank', 3),
        );
    }

    /** May vote on a motion that requires `$minRank` (staff admins always may). */
    public function canVote(User $user, int $minRank = 1): bool
    {
        return $this->policy->canVote($this->standings->standingOf($user), $minRank);
    }
}
