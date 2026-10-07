<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

use Application\Accounting\Services\FinanceGate;
use Domain\Accounting\Chart\AccountMap;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Api\CursorPaginator;

final class ListLedgerHandler
{
    /** @return array{data: list<mixed>, meta: array<string, mixed>} */
    public function __invoke(ListLedger $query): array
    {
        FinanceGate::authorize($query->actorId);
        $f = $query->filters;
        $chart = AccountMap::fromConfig()->chart;

        [$builder, $descending, $map] = match ($query->resource) {
            'entries' => [
                DB::table('ledger_entries')->where('chart', $chart)
                    ->when($f['journal'] ?? null, fn ($q, $v) => $q->where('journal_code', (string) $v))
                    ->when($f['source_type'] ?? null, fn ($q, $v) => $q->where('source_type', (string) $v))
                    ->when($f['from'] ?? null, fn ($q, $v) => $q->where('entry_date', '>=', (string) $v))
                    ->when($f['to'] ?? null, fn ($q, $v) => $q->where('entry_date', '<=', (string) $v)),
                true, self::entry(...),
            ],
            'accounts' => [
                DB::table('ledger_accounts')->where('chart', $chart), false,
                static fn (object $a): array => [
                    'id' => (int) $a->id, 'code' => (string) $a->code, 'name' => $a->name, 'class' => (int) $a->class,
                    'type' => $a->type, 'parent_id' => $a->parent_id === null ? null : (int) $a->parent_id, 'is_active' => (bool) $a->is_active,
                ],
            ],
            'documents' => [
                DB::table('ledger_documents')->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', (string) $v)), true,
                static fn (object $d): array => [
                    'id' => (int) $d->id, 'kind' => $d->kind, 'number' => $d->number, 'entry_id' => $d->entry_id === null ? null : (int) $d->entry_id,
                    'member_id' => $d->member_id === null ? null : (int) $d->member_id, 'amount_minor' => (int) $d->amount_minor,
                    'currency' => $d->currency, 'description' => $d->description, 'source_type' => $d->source_type,
                    'source_id' => $d->source_id, 'issued_at' => (string) $d->issued_at,
                ],
            ],
            'statement-lines' => [
                DB::table('ledger_statement_lines')
                    ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source', (string) $v))
                    ->when(filter_var($f['unmatched'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($q) => $q->whereNull('matched_line_id')),
                true,
                static fn (object $s): array => [
                    'id' => (int) $s->id, 'source' => $s->source, 'external_ref' => $s->external_ref, 'txn_date' => substr((string) $s->txn_date, 0, 10),
                    'amount_minor' => (int) $s->amount_minor, 'currency' => $s->currency, 'description' => $s->description,
                    'matched_line_id' => $s->matched_line_id === null ? null : (int) $s->matched_line_id,
                ],
            ],
            'budgets' => [
                DB::table('ledger_budgets')->when($f['year'] ?? null, fn ($q, $v) => $q->where('fiscal_year', (int) $v)), false,
                static fn (object $b): array => [
                    'id' => (int) $b->id, 'year' => (int) $b->fiscal_year, 'label' => $b->label, 'account_code' => $b->account_code,
                    'project_id' => $b->project_id === null ? null : (int) $b->project_id, 'amount_minor' => (int) $b->amount_minor, 'currency' => $b->currency,
                ],
            ],
            'periods' => [
                DB::table('ledger_periods'), true,
                static fn (object $p): array => [
                    'id' => (int) $p->id, 'year' => (int) $p->year, 'month' => (int) $p->month, 'status' => $p->status,
                    'closed_at' => $p->closed_at, 'closed_by' => $p->closed_by === null ? null : (int) $p->closed_by,
                ],
            ],
            'audit' => [
                DB::table('ledger_audit'), true,
                static fn (object $a): array => [
                    'id' => (int) $a->id, 'action' => $a->action, 'subject_type' => $a->subject_type, 'subject_id' => $a->subject_id,
                    'actor_id' => $a->actor_id === null ? null : (int) $a->actor_id, 'data' => json_decode((string) $a->data, true), 'created_at' => (string) $a->created_at,
                ],
            ],
            default => throw RuleViolation::notFound(),
        };

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, 'id', $descending, $map);
    }

    /** @return array<string, mixed> */
    public static function entry(object $e): array
    {
        return [
            'id' => (int) $e->id, 'number' => $e->number, 'journal' => $e->journal_code, 'date' => substr((string) $e->entry_date, 0, 10),
            'description' => $e->description, 'reference' => $e->reference, 'total_minor' => (int) $e->total_minor, 'currency' => $e->currency,
            'source_type' => $e->source_type, 'source_id' => $e->source_id, 'reversal_of' => $e->reversal_of === null ? null : (int) $e->reversal_of,
            'posted_by' => $e->posted_by === null ? null : (int) $e->posted_by, 'posted_at' => (string) $e->posted_at,
        ];
    }
}
