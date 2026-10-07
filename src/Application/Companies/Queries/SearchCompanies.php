<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyFilters;

/** Members browsing the registry: active companies only, public fields only, cursor paginated. */
final readonly class SearchCompanies
{
    public function __construct(
        public CompanyFilters $filters,
        public ?string $cursor = null,
        public ?int $limit = null,
    ) {}
}
