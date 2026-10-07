<?php

declare(strict_types=1);

namespace Domain\Benefits\Ports;

/** The member's tier rank (0 = not an approved member, 1..3) and whether they are staff. */
interface MemberTiers
{
    public function rankOf(int $userId): int;

    public function isAdmin(int $userId): bool;
}
