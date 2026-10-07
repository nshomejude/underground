<?php

declare(strict_types=1);

namespace Domain\Shared\Contracts;

/**
 * Whether a member (and their company) is in good standing: approved and, once dues exist, paid up.
 * Default binding: approved members are in good standing. The Dues work replaces the binding.
 */
interface CompanyStanding
{
    public function isInGoodStanding(int $userId): bool;
}
