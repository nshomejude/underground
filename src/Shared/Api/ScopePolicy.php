<?php

declare(strict_types=1);

namespace Shared\Api;

use App\Models\User;
use App\Services\MemberAccess;

/**
 * The most scopes an API key owned by this user may carry: capped by tier rank and
 * verification state. This only ever narrows; the MemberAccess rules still apply
 * unchanged inside each capability.
 */
final class ScopePolicy
{
    public function __construct(private readonly MemberAccess $access) {}

    /** @return list<string> */
    public function allowedFor(User $user): array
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

        return array_values(array_unique(array_intersect($scopes, array_keys($this->catalogue()))));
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
