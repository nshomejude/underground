<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyFilters;

/** Staff admins: the filtered registry as CSV rows, yielded lazily so the export streams. */
final readonly class ExportCompanies
{
    public function __construct(public int $actorId, public CompanyFilters $filters) {}
}
