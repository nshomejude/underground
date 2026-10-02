<?php

declare(strict_types=1);

namespace Domain\Plans\Services;

/** Moves a member's approved membership to another tier, so card, directory standing and voting rights follow at once. */
interface MemberTierUpgrader
{
    /** @return bool true when an approved membership was found and moved. */
    public function upgrade(int $userId, string $tierSlug): bool;
}
