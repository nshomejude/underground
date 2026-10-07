<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\Ledger;
use DateTimeImmutable;
use Domain\Accounting\Events\AccountingEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

/**
 * Closes one month, or (month null) the whole fiscal year. The period rows are
 * locked FOR UPDATE, the same rows every posting locks, so a posting either
 * commits before the close or sees the period closed.
 */
final class ClosePeriodHandler
{
    public function __construct(private readonly Ledger $ledger, private readonly FinanceAudit $audit, private readonly Outbox $outbox) {}

    public function __invoke(ClosePeriod $command): int
    {
        FinanceGate::authorize($command->actorId);

        if ($command->year < 2000 || $command->year > 2100 || ($command->month !== null && ($command->month < 1 || $command->month > 12))) {
            throw RuleViolation::invalid('Invalid period.', 'month');
        }

        $months = $command->month === null ? range(1, 12) : [$command->month];
        $closed = 0;

        foreach ($months as $month) {
            $date = new DateTimeImmutable(sprintf('%04d-%02d-01', $command->year, $month));

            $yearRow = DB::table('ledger_fiscal_years')->where('year', $command->year)->first();
            if ($yearRow?->status === 'closed') {
                throw RuleViolation::conflict("Fiscal year {$command->year} is already closed.");
            }

            $current = DB::table('ledger_periods')->where('year', $command->year)->where('month', $month)->lockForUpdate()->first();
            if ($current?->status === 'closed') {
                if ($command->month !== null) {
                    throw RuleViolation::conflict('This period is already closed.');
                }

                continue;
            }

            $periodId = $current === null ? $this->ledger->openPeriodFor($date) : (int) $current->id;

            DB::table('ledger_periods')->where('id', $periodId)->update([
                'status' => 'closed', 'closed_at' => now(), 'closed_by' => $command->actorId, 'updated_at' => now(),
            ]);
            $this->outbox->record(AccountingEvent::periodClosed($periodId, $command->year, $month, (string) $command->actorId));
            $closed++;
        }

        if ($command->month === null) {
            DB::table('ledger_fiscal_years')->where('year', $command->year)->lockForUpdate()->first();
            DB::table('ledger_fiscal_years')->where('year', $command->year)->update([
                'status' => 'closed', 'closed_at' => now(), 'closed_by' => $command->actorId, 'updated_at' => now(),
            ]);
        }

        $this->audit->record($command->month === null ? 'year.closed' : 'period.closed', 'fiscal_period',
            sprintf('%04d-%s', $command->year, $command->month === null ? 'all' : sprintf('%02d', $command->month)));

        return $closed;
    }
}
