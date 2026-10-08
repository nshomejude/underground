<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\FinancialPresenter;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\FinancialReport;

final class ListMyFinancialsHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
    ) {}

    /** @return array{company_id: int, can_manage: bool, reports: list<array<string, mixed>>, trend: array<string, mixed>} */
    public function __invoke(ListMyFinancials $query): array
    {
        $companyId = $this->access->myCompanyId($query->userId);
        $this->companies->view($companyId, $query->userId);
        if (! $this->access->canReadFinancials($companyId, $query->userId)) {
            throw RuleViolation::forbidden('Only the company owner or an admin can see its financial statements.');
        }

        $reports = FinancialReport::query()->with('revisions')->where('company_id', $companyId)
            ->when($query->fiscalYear !== null, fn ($q) => $q->where('fiscal_year', $query->fiscalYear))
            ->orderByDesc('fiscal_year')->get();

        if ($query->fiscalYear !== null && $reports->isEmpty()) {
            throw RuleViolation::notFound('No report for that year.');
        }

        return [
            'company_id' => $companyId,
            'can_manage' => $this->companies->roleOf($companyId, $query->userId)?->canManageProfile() === true,
            'reports' => $reports->map(fn (FinancialReport $r): array => FinancialPresenter::report($r, withRevisions: true))->all(),
            'trend' => FinancialPresenter::trend($reports),
        ];
    }
}
