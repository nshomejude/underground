<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** The owner (or a staff admin) lets another registered user act for the company as admin or staff. */
final readonly class AddCompanyMember
{
    public function __construct(
        public int $companyId,
        public int $actorId,
        public string $email,
        public string $role,
    ) {}
}
