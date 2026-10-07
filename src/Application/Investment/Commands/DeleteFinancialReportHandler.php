<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Investment\Models\FinancialReport;

final class DeleteFinancialReportHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
        private readonly CompanyDocumentVault $vault,
    ) {}

    public function __invoke(DeleteFinancialReport $command): void
    {
        $companyId = $this->access->myCompanyId($command->actorId);
        $this->companies->manage($companyId, $command->actorId);

        $report = FinancialReport::query()->where('company_id', $companyId)->where('fiscal_year', $command->fiscalYear)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('No report for that year.');

        if ($report->status !== 'draft' || $report->revision > 1) {
            throw RuleViolation::conflict('A report that was submitted is kept; correct it instead.', 'status');
        }

        if ($report->attachment_path !== null) {
            $this->vault->delete($report->attachment_path);
        }

        $report->delete();
    }
}
