<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: planned vs actual beneficiary counts for a category (region uses label = region name). */
final readonly class RecordBeneficiaries
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $category,
        public string $label,
        public int $planned,
        public int $actual,
    ) {}
}
