<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use App\Models\User;
use Application\Membership\Queries\FindMembershipApplicationByEmail;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Network\Access\MemberStanding;
use Domain\Network\Access\MemberStandingReader;

/**
 * Reads a member's standing from the user, their approved application, their
 * identity verification and their profile. The tier is cached per instance
 * (as the old MemberAccess did); everything else is read fresh.
 */
final class EloquentMemberStandingReader implements MemberStandingReader
{
    /** @var array<int, ?string> */
    private array $tierCache = [];

    public function __construct(private readonly FindMembershipApplicationByEmail $findApplication) {}

    public function standing(int $userId): ?MemberStanding
    {
        $user = User::query()->find($userId);

        return $user === null ? null : $this->standingOf($user);
    }

    public function standingOf(User $user): MemberStanding
    {
        $slug = $this->tierSlugOf($user);

        return new MemberStanding(
            userId: (int) $user->id,
            name: (string) $user->name,
            email: (string) $user->email,
            isAdmin: (bool) $user->is_admin,
            emailVerified: $user->hasVerifiedEmail(),
            tierSlug: $slug,
            tierRank: $slug === null ? 0 : (int) config('network.tier_ranks.'.$slug, 1),
            identityVerified: $user->isIdentityVerified(),
            profileVisibility: (string) ($user->profile?->visibility ?? 'members'),
        );
    }

    public function tierSlugOf(User $user): ?string
    {
        if (array_key_exists($user->id, $this->tierCache)) {
            return $this->tierCache[$user->id];
        }

        $application = ($this->findApplication)($user->email);

        return $this->tierCache[$user->id] = $application !== null && $application->status() === MembershipApplicationStatus::Approved
            ? $application->tier->value
            : null;
    }
}
