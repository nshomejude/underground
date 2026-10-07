<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: record the KPI's actual value at a date (history is kept). */
final readonly class RecordKpiReading
{
    public function __construct(
        public int $actorId,
        public int $kpiId,
        public float $value,
        public string $asOf,
    ) {}
}
