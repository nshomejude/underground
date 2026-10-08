<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

/** Make a staff user the member's account manager (null clears it). */
final readonly class AssignAccountManager
{
    public function __construct(public string $reference, public ?int $managerId, public int $adminId) {}
}
