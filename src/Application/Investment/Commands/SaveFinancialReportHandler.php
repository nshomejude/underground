<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\FinancialInput;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Investment\Models\FinancialReport;
use Infrastructure\Investment\Models\FinancialRevision;

final class SaveFinancialReportHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
        private readonly CompanyDocumentVault $vault,
    ) {}

    public function __invoke(SaveFinancialReport $command): int
    {
        if ($command->fiscalYear < FinancialInput::minYear() || $command->fiscalYear > FinancialInput::maxYear()) {
            throw RuleViolation::invalid('Choose a fiscal year that has started.', 'fiscal_year');
        }

        $companyId = $this->access->myCompanyId($command->actorId);
        $this->companies->manage($companyId, $command->actorId);

        $report = FinancialReport::query()->where('company_id', $companyId)->where('fiscal_year', $command->fiscalYear)->lockForUpdate()->first()
            ?? new FinancialReport(['company_id' => $companyId, 'fiscal_year' => $command->fiscalYear, 'status' => 'draft', 'revision' => 1, 'currency' => 'XAF']);

        if ($report->exists && ! $report->statusEnum()->isEditedInPlace()) {
            FinancialRevision::query()->create([
                'report_id' => $report->id,
                'revision' => $report->revision,
                'status' => $report->status,
                'snapshot' => $report->only([...FinancialReport::FIGURES, 'currency', 'attachment_name', 'submitted_at', 'review_note']),
                'created_by' => $command->actorId,
            ]);

            $report->forceFill(['revision' => $report->revision + 1, 'status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null]);
        }

        $report->fill(FinancialInput::columns($command->figures));

        if ($command->attachmentPath !== null) {
            $stored = $this->vault->store($companyId, $command->attachmentPath);
            $report->forceFill([
                'attachment_path' => $stored['path'],
                'attachment_name' => mb_substr((string) $command->attachmentName, 0, 200) ?: 'statements',
                'attachment_mime' => $stored['mime'],
            ]);
        }

        $report->save();

        return $report->id;
    }
}
