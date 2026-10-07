<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Finance admin: record how money was spent. Above the threshold a second approver is needed. */
final readonly class RecordProjectExpense
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public int $amountMinor,
        public string $category,
        public ?string $supplier,
        public string $description,
        public string $spentOn,
        public ?string $receiptPath,
    ) {}
}
