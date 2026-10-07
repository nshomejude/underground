<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Catalog;
use Domain\Projects\Events\ExpenseRecorded;
use Domain\Projects\ProjectStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

/**
 * Expenses at or below projects.expense_second_approval_minor are recorded at once; above it they wait
 * for a different finance admin (maker-checker). Only recorded expenses are public and emit the event.
 */
final class RecordProjectExpenseHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(RecordProjectExpense $c): int
    {
        $this->access->assertFinance($c->actorId);

        if ($c->amountMinor <= 0) {
            throw RuleViolation::invalid('The amount must be positive.', 'amount_minor');
        }
        if (! array_key_exists($c->category, Catalog::EXPENSE_CATEGORIES)) {
            throw RuleViolation::invalid('Unknown expense category.', 'category');
        }

        $project = $this->access->managed($c->projectId, lock: true);
        if (in_array($project->status, [ProjectStatus::Draft, ProjectStatus::Cancelled], true)) {
            throw RuleViolation::conflict('Expenses cannot be recorded on a draft or cancelled project.');
        }

        $needsApproval = $c->amountMinor > (int) config('projects.expense_second_approval_minor', 1_000_000);

        $expense = ProjectExpense::query()->create([
            'project_id' => $project->id,
            'amount_minor' => $c->amountMinor,
            'currency' => $project->currency,
            'category' => $c->category,
            'supplier' => $c->supplier,
            'description' => $c->description,
            'spent_on' => $c->spentOn,
            'receipt_path' => $c->receiptPath,
            'status' => $needsApproval ? 'pending_approval' : 'recorded',
            'recorded_by' => $c->actorId,
            'recorded_at' => $needsApproval ? null : now(),
        ]);

        $this->audit->record($project->id, $c->actorId, $needsApproval ? 'expense.submitted' : 'expense.recorded', [
            'expense_id' => $expense->id, 'amount_minor' => $c->amountMinor, 'category' => $c->category,
        ], $needsApproval ? null : self::event($expense->fresh()));

        return (int) $expense->id;
    }

    public static function event(ProjectExpense $expense): ExpenseRecorded
    {
        return new ExpenseRecorded((string) $expense->id, (string) $expense->recorded_by, [
            'expense_id' => (string) $expense->id,
            'project_id' => (string) $expense->project_id,
            'amount_minor' => (int) $expense->amount_minor,
            'currency' => (string) $expense->currency,
            'category' => (string) $expense->category,
            'recorded_by' => (int) $expense->recorded_by,
            'recorded_at' => $expense->recorded_at?->toIso8601String(),
        ]);
    }
}
