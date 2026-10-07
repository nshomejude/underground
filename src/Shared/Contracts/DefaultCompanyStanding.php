<?php

declare(strict_types=1);

namespace Shared\Contracts;

use App\Models\User;
use App\Services\MemberAccess;
use Domain\Shared\Contracts\CompanyStanding;

/** Until dues exist: an approved member with network access is in good standing. */
final class DefaultCompanyStanding implements CompanyStanding
{
    public function __construct(private readonly MemberAccess $access) {}

    public function isInGoodStanding(int $userId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && $this->access->canUseNetwork($user);
    }
}
