<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Outbox\Outbox;

final class SubmitFinancialReportHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SubmitFinancialReport $command): void
    {
        $companyId = $this->access->myCompanyId($command->actorId);
        $company = $this->companies->manage($companyId, $command->actorId);

        $report = FinancialReport::query()->where('company_id', $companyId)->where('fiscal_year', $command->fiscalYear)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('No report for that year.');

        $report->statusEnum()->assertCanSubmit();

        if ($report->revenue_minor === null) {
            throw RuleViolation::invalid('Enter at least the revenue before submitting.', 'revenue_minor');
        }

        $report->forceFill(['status' => 'submitted', 'submitted_by' => $command->actorId, 'submitted_at' => now(), 'review_note' => null])->save();

        $this->outbox->record(InvestmentEvent::financialsSubmitted(
            // The owner (or, for an owner-less company, the submitting member) owns the event: webhooks fail closed.
            $report->id, $companyId, $company->ownerId() ?? $command->actorId, $report->fiscal_year,
            $report->revenue_minor, $report->net_profit_minor, $report->currency, $report->revision, $command->actorId,
        ));
    }
}
