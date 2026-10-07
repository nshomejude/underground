<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Infrastructure\Companies\Models\Company;

final class AdminListCompaniesHandler
{
    public function __construct(private readonly CompanyAccess $access) {}

    public function __invoke(AdminListCompanies $query): LengthAwarePaginator
    {
        $this->access->adminOnly($query->actorId);

        return $query->filters->apply(Company::query())
            ->withCount(['members', 'documents as pending_documents_count' => fn ($q) => $q->where('status', 'pending')])
            ->orderBy('legal_name')->orderBy('id')
            ->paginate(max(1, min(100, $query->perPage)))
            ->withQueryString();
    }
}
