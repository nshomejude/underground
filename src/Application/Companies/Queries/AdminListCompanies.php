<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyFilters;

/** Staff admins: every company, filtered by name, sector, region, status and owner tier. */
final readonly class AdminListCompanies
{
    public function __construct(public int $actorId, public CompanyFilters $filters, public int $perPage = 25) {}
}
