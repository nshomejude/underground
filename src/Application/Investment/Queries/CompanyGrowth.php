<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/**
 * FECAPME growth analytics over submitted/acknowledged XAF reports.
 * groupBy: sector|region|size_band (aggregates) or company (per-company trends, staff only).
 * Non-staff callers (verified investors / partners) only get aggregates, and buckets with fewer
 * than 5 companies are suppressed. Staff may ask for unsuppressed figures.
 */
final readonly class CompanyGrowth
{
    public const MIN_BUCKET = 5;

    public function __construct(
        public int $viewerId,
        public string $groupBy = 'sector',
        public ?int $year = null,
        public bool $suppress = true,
    ) {}
}
