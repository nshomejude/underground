<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: add a goal/KPI with baseline and target. */
final readonly class DefineProjectKpi
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $name,
        public string $unit,
        public float $baseline,
        public float $target,
    ) {}
}
