<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** A staff admin moves a company through its lifecycle (CompanyStatus). */
final readonly class ChangeCompanyStatus
{
    public function __construct(
        public int $companyId,
        public int $actorId,
        public string $status,
    ) {}
}
