<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyFilters;
use Application\Companies\Support\CompanyPresenter;
use Domain\Companies\ValueObjects\CompanyStatus;
use Infrastructure\Companies\Models\Company;
use Shared\Api\CursorPaginator;

final class SearchCompaniesHandler
{
    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(SearchCompanies $query): array
    {
        // Status is not a member-facing filter: only listed (active) companies are searchable.
        $filters = new CompanyFilters($query->filters->q, $query->filters->sector, $query->filters->region, CompanyStatus::Active->value);

        return CursorPaginator::paginate(
            $filters->apply(Company::query()),
            $query->cursor,
            $query->limit,
            'id',
            map: static fn (Company $c): array => CompanyPresenter::public($c),
        );
    }
}
