<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

use Application\Accounting\Services\FinanceGate;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final class GetEntryHandler
{
    /** @return array<string, mixed> */
    public function __invoke(GetEntry $query): array
    {
        FinanceGate::authorize($query->actorId);

        $entry = DB::table('ledger_entries')->where('id', $query->entryId)->first() ?? throw RuleViolation::notFound('No such entry.');

        $lines = DB::table('ledger_lines as l')->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.entry_id', $entry->id)->orderBy('l.id')
            ->get(['l.id', 'l.account_code', 'a.name', 'l.debit_minor', 'l.credit_minor', 'l.project_id', 'l.member_id', 'l.memo'])
            ->map(static fn (object $l): array => [
                'id' => (int) $l->id, 'account_code' => (string) $l->account_code, 'account_name' => $l->name,
                'debit_minor' => (int) $l->debit_minor, 'credit_minor' => (int) $l->credit_minor,
                'project_id' => $l->project_id === null ? null : (int) $l->project_id,
                'member_id' => $l->member_id === null ? null : (int) $l->member_id, 'memo' => $l->memo,
            ])->all();

        return ListLedgerHandler::entry($entry) + [
            'lines' => $lines,
            'reversed_by' => ($r = DB::table('ledger_entries')->where('reversal_of', $entry->id)->value('id')) === null ? null : (int) $r,
            'documents' => DB::table('ledger_documents')->where('entry_id', $entry->id)->orderBy('id')->get(['id', 'kind', 'number'])
                ->map(static fn (object $d): array => ['id' => (int) $d->id, 'kind' => $d->kind, 'number' => $d->number])->all(),
        ];
    }
}
