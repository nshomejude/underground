<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Outbox\Outbox;

final class ReviewFinancialReportHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ReviewFinancialReport $command): void
    {
        $this->access->financeOnly($command->actorId);

        $report = FinancialReport::query()->whereKey($command->reportId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Report not found.');

        $report->statusEnum()->assertCanReview();

        if (! $command->acknowledge && trim((string) $command->note) === '') {
            throw RuleViolation::invalid('Explain what the company should check.', 'note');
        }

        $status = $command->acknowledge ? 'acknowledged' : 'queried';
        $report->forceFill(['status' => $status, 'reviewed_by' => $command->actorId, 'reviewed_at' => now(), 'review_note' => $command->note])->save();

        $this->access->log(null, $command->actorId, 'financials.'.$status, 'financial_report', $report->id, $command->note);
        $this->outbox->record(InvestmentEvent::financialsReviewed($report->id, $report->company_id, $report->fiscal_year, $status, $command->actorId));
    }
}
