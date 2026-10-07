<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Finance admin (not the recorder): approve an expense held for a second approval. */
final readonly class ApproveProjectExpense
{
    public function __construct(
        public int $actorId,
        public int $expenseId,
    ) {}
}
