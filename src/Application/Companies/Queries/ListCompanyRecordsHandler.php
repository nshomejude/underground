<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyRecords;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\CompanyBranch;
use Infrastructure\Companies\Models\CompanyOffering;
use Infrastructure\Companies\Models\CompanyPerson;

final class ListCompanyRecordsHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly GetListedCompanyHandler $companies,
    ) {}

    /** @return list<array<string, mixed>> */
    public function __invoke(ListCompanyRecords $query): array
    {
        $company = ($this->companies)(new GetListedCompany($query->idOrSlug, $query->viewerId));
        $insider = $this->access->roleOf($company->id, $query->viewerId) !== null || $this->access->isAdmin($query->viewerId);

        return match ($query->kind) {
            CompanyRecords::OFFERING => $company->offerings()
                ->when(! $insider, fn ($q) => $q->where('is_published', true))
                ->get()->map(fn (CompanyOffering $o): array => CompanyPresenter::offering($o))->values()->all(),
            CompanyRecords::PERSON => $company->people()
                ->when(! $insider, fn ($q) => $q->where('is_public', true))
                ->get()->map(fn (CompanyPerson $p): array => CompanyPresenter::person($p, $insider))->values()->all(),
            CompanyRecords::BRANCH => $company->branches()->get()->map(fn (CompanyBranch $b): array => CompanyPresenter::branch($b))->values()->all(),
            default => throw RuleViolation::notFound(),
        };
    }
}
