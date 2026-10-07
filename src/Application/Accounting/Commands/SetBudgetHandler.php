<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final class SetBudgetHandler
{
    public function __construct(private readonly FinanceAudit $audit) {}

    public function __invoke(SetBudget $command): int
    {
        FinanceGate::authorize($command->actorId);

        if ($command->accountCode === null && $command->projectId === null) {
            throw RuleViolation::invalid('A budget targets an account, a project, or both.', 'account_code');
        }
        if ($command->accountCode !== null && ! preg_match('/^\d{1,20}$/', $command->accountCode)) {
            throw RuleViolation::invalid('The account code must be digits.', 'account_code');
        }
        if ($command->amountMinor < 0) {
            throw RuleViolation::invalid('A budget cannot be negative.', 'amount_minor');
        }
        if (trim($command->label) === '') {
            throw RuleViolation::invalid('A label is required.', 'label');
        }

        $key = ['fiscal_year' => $command->year, 'account_code' => $command->accountCode, 'project_id' => $command->projectId];
        $query = DB::table('ledger_budgets')->where('fiscal_year', $command->year);
        $command->accountCode === null ? $query->whereNull('account_code') : $query->where('account_code', $command->accountCode);
        $command->projectId === null ? $query->whereNull('project_id') : $query->where('project_id', $command->projectId);
        $existing = $query->lockForUpdate()->value('id');
        $values = ['label' => $command->label, 'amount_minor' => $command->amountMinor, 'currency' => strtoupper($command->currency), 'updated_at' => now()];

        if ($existing !== null) {
            DB::table('ledger_budgets')->where('id', $existing)->update($values);
            $id = (int) $existing;
        } else {
            $id = (int) DB::table('ledger_budgets')->insertGetId($key + $values + ['created_at' => now()]);
        }

        $this->audit->record('budget.set', 'budget', $id, ['amount_minor' => $command->amountMinor]);

        return $id;
    }
}
