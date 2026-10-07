<?php

declare(strict_types=1);

namespace Infrastructure\Benefits;

use App\Models\User;
use App\Services\MemberAccess;
use Domain\Benefits\Ports\MemberTiers;

/** Reads the tier rank through the shared MemberAccess facade (approved application => tier). */
final class MemberAccessTiers implements MemberTiers
{
    public function __construct(private readonly MemberAccess $access) {}

    public function rankOf(int $userId): int
    {
        $user = User::query()->find($userId);

        return $user === null ? 0 : $this->access->tierRank($user);
    }

    public function isAdmin(int $userId): bool
    {
        return (bool) User::query()->whereKey($userId)->value('is_admin');
    }
}
