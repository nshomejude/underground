<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: set the funding goal, schedule, region, summary and public visibility. */
final readonly class UpdateProjectFunding
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public ?int $fundingGoalMinor,
        public string $currency,
        public ?string $startDate,
        public ?string $endDate,
        public ?string $region,
        public ?string $summary,
        public bool $isPublic,
    ) {}
}
