<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.expense.recorded.v1: an expense became part of the public spending record. */
final class ExpenseRecorded extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.expense.recorded.v1';
    }

    public function aggregateType(): string
    {
        return 'expense';
    }
}
