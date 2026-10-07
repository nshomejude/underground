<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use DateTimeImmutable;
use Domain\Accounting\Chart\AccountMap;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Domain\Accounting\Events\AccountingEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

/**
 * The only writer of ledger_entries / ledger_lines. Posting is insert-only:
 * an entry is posted (immutable) the moment it is written; corrections are
 * reversals. Every posting records accounting.entry.posted.v1 in the outbox.
 */
final class Ledger
{
    public function __construct(private readonly Sequences $sequences, private readonly Outbox $outbox) {}

    public function map(): AccountMap
    {
        return AccountMap::fromConfig();
    }

    public function post(EntryDraft $draft, ?string $eventId = null, ?int $postedBy = null, ?int $reversalOf = null): int
    {
        return DB::transaction(function () use ($draft, $eventId, $postedBy, $reversalOf): int {
            $map = $this->map();
            $accounts = $this->resolveAccounts($map, $draft->lines);
            $period = $this->openPeriodFor($draft->date);

            if (! DB::table('ledger_journals')->where('code', $draft->journal)->exists()) {
                throw RuleViolation::invalid("Unknown journal {$draft->journal}.", 'journal');
            }

            $year = (int) $draft->date->format('Y');
            $sequence = $this->sequences->next('journal:'.$draft->journal, $year);
            $number = sprintf('%s-%d-%06d', $draft->journal, $year, $sequence);
            $date = $draft->date->format('Y-m-d');

            $entryId = (int) DB::table('ledger_entries')->insertGetId([
                'number' => $number,
                'journal_code' => $draft->journal,
                'fiscal_year' => $year,
                'sequence' => $sequence,
                'entry_date' => $date,
                'period_id' => $period,
                'chart' => $map->chart,
                'description' => mb_substr($draft->description, 0, 500),
                'reference' => $draft->reference,
                'total_minor' => $draft->totalDebit(),
                'currency' => $draft->currency,
                'source_type' => $draft->sourceType,
                'source_id' => $draft->sourceId,
                'event_id' => $eventId,
                'posted_by' => $postedBy,
                'reversal_of' => $reversalOf,
                'posted_at' => now(),
            ]);

            DB::table('ledger_lines')->insert(array_map(static fn (EntryLine $line, array $account): array => [
                'entry_id' => $entryId,
                'account_id' => $account['id'],
                'account_code' => $account['code'],
                'debit_minor' => $line->debitMinor,
                'credit_minor' => $line->creditMinor,
                'currency' => $draft->currency,
                'entry_date' => $date,
                'project_id' => $line->projectId,
                'member_id' => $line->memberId,
                'memo' => $line->memo === null ? null : mb_substr($line->memo, 0, 255),
            ], $draft->lines, $accounts));

            $this->outbox->record(AccountingEvent::entryPosted(
                $entryId, $draft->journal, $draft->totalDebit(), $draft->currency, $draft->sourceType, $draft->sourceId,
                $postedBy === null ? null : (string) $postedBy,
            ));

            return $entryId;
        });
    }

    /** Posts the mirror image of an entry, dated $date (default: the original date, or today if that period is closed). */
    public function reverse(int $entryId, ?int $postedBy, string $reason, ?DateTimeImmutable $date = null): int
    {
        return DB::transaction(function () use ($entryId, $postedBy, $reason, $date): int {
            $entry = DB::table('ledger_entries')->where('id', $entryId)->lockForUpdate()->first()
                ?? throw RuleViolation::notFound('No such entry.');

            if ($entry->reversal_of !== null) {
                throw RuleViolation::conflict('A reversal cannot itself be reversed; post a new entry instead.');
            }
            if (DB::table('ledger_entries')->where('reversal_of', $entryId)->exists()) {
                throw RuleViolation::conflict('This entry has already been reversed.');
            }

            $lines = DB::table('ledger_lines')->where('entry_id', $entryId)->orderBy('id')->get()
                ->map(static fn (object $l): EntryLine => ((int) $l->debit_minor > 0
                    ? EntryLine::credit($l->account_code, (int) $l->debit_minor, $l->project_id === null ? null : (int) $l->project_id, $l->member_id === null ? null : (int) $l->member_id, $l->memo, true)
                    : EntryLine::debit($l->account_code, (int) $l->credit_minor, $l->project_id === null ? null : (int) $l->project_id, $l->member_id === null ? null : (int) $l->member_id, $l->memo, true)))
                ->all();

            $date ??= $this->isOpen(new DateTimeImmutable($entry->entry_date)) ? new DateTimeImmutable($entry->entry_date) : now()->startOfDay()->toDateTimeImmutable();

            return $this->post(new EntryDraft(
                $entry->journal_code, $date, 'Contre-passation de '.$entry->number.' : '.$reason, $lines,
                $entry->currency, 'reversal', (string) $entryId, $entry->number,
            ), null, $postedBy, $entryId);
        });
    }

    public function isOpen(DateTimeImmutable $date): bool
    {
        $year = DB::table('ledger_fiscal_years')->where('year', (int) $date->format('Y'))->value('status');
        $period = DB::table('ledger_periods')->where('year', (int) $date->format('Y'))->where('month', (int) $date->format('n'))->value('status');

        return $year !== 'closed' && $period !== 'closed';
    }

    /** Ensures the fiscal year and month exist, locks the period row and rejects a closed one. */
    public function openPeriodFor(DateTimeImmutable $date, bool $lock = true): int
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');
        $now = now();

        DB::table('ledger_fiscal_years')->insertOrIgnore(['year' => $year, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
        $fiscalYear = DB::table('ledger_fiscal_years')->where('year', $year)->first();

        if ($fiscalYear->status === 'closed') {
            throw RuleViolation::conflict("Fiscal year {$year} is closed.", 'date');
        }

        DB::table('ledger_periods')->insertOrIgnore([
            'fiscal_year_id' => $fiscalYear->id, 'year' => $year, 'month' => $month, 'status' => 'open',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $query = DB::table('ledger_periods')->where('year', $year)->where('month', $month);
        $period = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($period->status === 'closed') {
            throw RuleViolation::conflict(sprintf('Period %04d-%02d is closed.', $year, $month), 'date');
        }

        return (int) $period->id;
    }

    /**
     * @param  list<EntryLine>  $lines
     * @return list<array{id: int, code: string}>
     */
    private function resolveAccounts(AccountMap $map, array $lines): array
    {
        $codes = array_map(static fn (EntryLine $l): string => $l->isCode ? $l->account : $map->code($l->account), $lines);

        $rows = DB::table('ledger_accounts')->where('chart', $map->chart)->whereIn('code', array_unique($codes))
            ->get(['id', 'code', 'is_active'])->keyBy('code');

        return array_map(static function (string $code) use ($rows): array {
            $row = $rows->get($code);
            if ($row === null || ! $row->is_active) {
                throw RuleViolation::invalid("Account {$code} does not exist or is inactive in the active chart.", 'lines');
            }

            return ['id' => (int) $row->id, 'code' => $code];
        }, $codes);
    }
}
