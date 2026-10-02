<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Plans;

use App\Models\User;
use Domain\Plans\Services\MemberTierUpgrader;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;

/** Moves the member's approved application to the requested tier. */
final class EloquentMemberTierUpgrader implements MemberTierUpgrader
{
    public function upgrade(int $userId, string $tierSlug): bool
    {
        $email = User::query()->whereKey($userId)->value('email');
        $tierId = MembershipTierRecord::query()->where('slug', $tierSlug)->value('id');

        if ($email === null || $tierId === null) {
            return false;
        }

        return MembershipApplicationRecord::query()
            ->where('email', $email)
            ->where('status', 'approved')
            ->update(['tier_id' => $tierId]) > 0;
    }
}
