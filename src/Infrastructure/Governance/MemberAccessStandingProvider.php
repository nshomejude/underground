<?php

declare(strict_types=1);

namespace Infrastructure\Governance;

use App\Models\User;
use App\Services\MemberAccess;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\ValueObjects\MemberStanding;

/** Builds a member's voting standing from the facts MemberAccess already knows. */
final class MemberAccessStandingProvider implements MemberStandingProvider
{
    public function __construct(private readonly MemberAccess $access) {}

    public function for(int $userId): MemberStanding
    {
        return $this->forUser(User::query()->findOrFail($userId));
    }

    public function forUser(User $user): MemberStanding
    {
        return new MemberStanding(
            userId: (int) $user->id,
            isAdmin: (bool) $user->is_admin,
            tierRank: $this->access->tierRank($user),
            identityVerified: $this->access->isIdentityVerified($user),
            networkAccess: $this->access->canUseNetwork($user),
        );
    }
}
