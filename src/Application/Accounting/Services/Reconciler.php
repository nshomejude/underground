<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use DateTimeImmutable;
use Domain\Accounting\Chart\AccountMap;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bank / provider statement reconciliation. A statement line (+ in, - out) is
 * matched to one ledger line on the source's clearing account with the same
 * amount on the matching side: first by reference (provider transaction id),
 * then by amount within ±match_window_days. Each ledger line matches at most once.
 */
final class Reconciler
{
    public function accountCodeFor(string $source): string
    {
        $logical = config("accounting.statement_sources.{$source}")
            ?? throw RuleViolation::invalid('Unknown statement source.', 'source');

        return AccountMap::fromConfig()->code((string) $logical);
    }

    public function autoMatch(string $source): int
    {
        $code = $this->accountCodeFor($source);
        $window = (int) config('accounting.match_window_days', 3);
        $matched = 0;

        $ids = DB::table('ledger_statement_lines')->where('source', $source)->whereNull('matched_line_id')->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            $line = DB::table('ledger_statement_lines')->where('id', $id)->lockForUpdate()->first();
            if ($line === null || $line->matched_line_id !== null) {
                continue;
            }

            $date = new DateTimeImmutable($line->txn_date);
            $candidates = $this->candidates($code, (int) $line->amount_minor, (string) $line->currency)
                ->where('ledger_lines.entry_date', '>=', $date->modify("-{$window} days")->format('Y-m-d'))
                ->where('ledger_lines.entry_date', '<=', $date->modify("+{$window} days")->format('Y-m-d'));

            $byRef = (clone $candidates)->where('ledger_entries.reference', $line->external_ref)->orderBy('ledger_lines.id')->value('ledger_lines.id');
            $lineId = $byRef ?? $candidates->orderBy('ledger_lines.id')->value('ledger_lines.id');

            if ($lineId !== null) {
                $this->link((int) $id, (int) $lineId);
                $matched++;
            }
        }

        return $matched;
    }

    public function matchManually(int $statementLineId, int $ledgerLineId): void
    {
        $line = DB::table('ledger_statement_lines')->where('id', $statementLineId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('No such statement line.');

        if ($line->matched_line_id !== null) {
            throw RuleViolation::conflict('This statement line is already reconciled.');
        }

        $ok = $this->candidates($this->accountCodeFor($line->source), (int) $line->amount_minor, (string) $line->currency)
            ->where('ledger_lines.id', $ledgerLineId)->exists();

        if (! $ok) {
            throw RuleViolation::invalid('That ledger line is not an unreconciled line of the same account, side and amount.', 'ledger_line_id');
        }

        $this->link($statementLineId, $ledgerLineId);
    }

    private function candidates(string $code, int $amount, string $currency): Builder
    {
        return DB::table('ledger_lines')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_lines.account_code', $code)
            ->where('ledger_entries.chart', AccountMap::fromConfig()->chart)
            ->where('ledger_lines.currency', $currency)
            ->where($amount >= 0 ? 'ledger_lines.debit_minor' : 'ledger_lines.credit_minor', abs($amount))
            ->whereNotExists(fn ($q) => $q->from('ledger_statement_lines as s')->whereColumn('s.matched_line_id', 'ledger_lines.id'));
    }

    private function link(int $statementLineId, int $ledgerLineId): void
    {
        DB::table('ledger_statement_lines')->where('id', $statementLineId)
            ->update(['matched_line_id' => $ledgerLineId, 'matched_at' => now(), 'updated_at' => now()]);
    }
}
