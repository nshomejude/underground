<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** FECAPME finance staff acknowledge a submitted report, or query it with a note for the company. */
final readonly class ReviewFinancialReport
{
    public function __construct(
        public int $reportId,
        public int $actorId,
        public bool $acknowledge,
        public ?string $note = null,
    ) {}
}
