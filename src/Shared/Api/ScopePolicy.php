<?php

declare(strict_types=1);

namespace Shared\Api;

use App\Models\User;
use App\Services\MemberAccess;

/**
 * STAND-IN for the shared core's scope policy: which scopes a member's keys may carry.
 * Caps by tier only; the real one also considers verification state.
 */
class ScopePolicy
{
    public function __construct(private readonly MemberAccess $access) {}

    /** @return list<string> */
    public function allowedFor(User $user): array
    {
        if (! $this->access->isApprovedMember($user)) {
            return [];
        }

        $all = array_keys((array) config('api.scopes', []));

        return $this->access->tierRank($user) >= 2
            ? $all
            : array_values(array_filter($all, fn ($s) => str_ends_with($s, ':read') || $s === 'webhooks:manage'));
    }
}
