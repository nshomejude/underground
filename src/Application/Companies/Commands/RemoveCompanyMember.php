<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** The owner (or a staff admin) stops a user acting for the company. The last owner cannot be removed. */
final readonly class RemoveCompanyMember
{
    public function __construct(public int $companyId, public int $actorId, public int $userId) {}
}
