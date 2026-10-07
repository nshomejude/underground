<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class ApproveProjectExpenseHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(ApproveProjectExpense $c): void
    {
        $this->access->assertFinance($c->actorId);

        $expense = ProjectExpense::query()->whereKey($c->expenseId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Expense not found.');

        if ($expense->status !== 'pending_approval') {
            throw RuleViolation::conflict('This expense is not awaiting approval.');
        }
        if ((int) $expense->recorded_by === $c->actorId) {
            throw RuleViolation::forbidden('A second finance administrator must approve this expense.');
        }

        $expense->forceFill(['status' => 'recorded', 'approved_by' => $c->actorId, 'recorded_at' => now()])->save();

        $this->audit->record((int) $expense->project_id, $c->actorId, 'expense.approved',
            ['expense_id' => $expense->id], RecordProjectExpenseHandler::event($expense->fresh()));
    }
}
