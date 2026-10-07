<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: mark a milestone as reached. */
final readonly class CompleteProjectMilestone
{
    public function __construct(
        public int $actorId,
        public int $milestoneId,
    ) {}
}
