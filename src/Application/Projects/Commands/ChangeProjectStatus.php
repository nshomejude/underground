<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: move the project through its lifecycle (see ProjectStatus). */
final readonly class ChangeProjectStatus
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $to,
    ) {}
}
