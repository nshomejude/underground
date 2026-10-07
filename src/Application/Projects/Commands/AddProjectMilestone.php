<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: add a timeline milestone. */
final readonly class AddProjectMilestone
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $title,
        public ?string $dueDate,
    ) {}
}
