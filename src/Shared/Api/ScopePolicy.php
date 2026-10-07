<?php

declare(strict_types=1);

namespace Shared\Api;

use App\Models\User;
use App\Services\MemberAccess;

/**
 * The most scopes an API key owned by this user may carry: member scopes capped by tier
 * rank and verification state, plus the staff scopes (api.staff_scopes) this user may hold
 * right now (StaffApiGuard: admin with 2FA, finance, or the scope's partner/operator gate).
 * This only ever narrows; the MemberAccess rules still apply unchanged inside each capability.
 */
final class ScopePolicy
{
    public function __construct(private readonly MemberAccess $access) {}

    /** @return list<string> */
    public function allowedFor(User $user): array
    {
        $staff = array_values(array_filter(array_keys(StaffApiGuard::scopes()), fn (string $scope) => StaffApiGuard::mayHold($user, $scope)));

        return array_values(array_unique(array_merge($this->memberScopesFor($user), $staff)));
    }

    /** @return list<string> */
    private function memberScopesFor(User $user): array
    {
        if (! $this->access->canUseNetwork($user)) {
            return [];
        }

        $rank = $this->access->tierRank($user);
        $scopes = [];

        foreach ((array) config('api.tier_scopes', []) as $tierRank => $granted) {
            if ((int) $tierRank <= $rank) {
                $scopes = array_merge($scopes, $granted);
            }
        }

        if (! $this->access->isIdentityVerified($user)) {
            $scopes = array_diff($scopes, (array) config('api.identity_verified_scopes', []));
        }

        // Staff scopes never come from a tier, whatever a provider merged into tier_scopes.
        return array_values(array_diff(array_unique(array_intersect($scopes, array_keys($this->catalogue()))), array_keys(StaffApiGuard::scopes())));
    }

    /** @return array<string, string> scope => description, member and staff scopes */
    public function describe(): array
    {
        return $this->catalogue() + StaffApiGuard::scopes();
    }

    /**
     * What a key can actually carry: the requested scopes limited to those allowed.
     *
     * @param  list<string>  $requested
     * @return list<string>
     */
    public function grantable(User $user, array $requested): array
    {
        return array_values(array_intersect($requested, $this->allowedFor($user)));
    }

    public function permits(User $user, string $scope): bool
    {
        return in_array($scope, $this->allowedFor($user), true);
    }

    /** @return array<string, string> scope => description */
    public function catalogue(): array
    {
        return (array) config('api.scopes', []);
    }
}
