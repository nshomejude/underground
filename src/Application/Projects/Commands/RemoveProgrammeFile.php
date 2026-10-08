<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: remove a programme file or partner entry (and its stored bytes). */
final readonly class RemoveProgrammeFile
{
    public function __construct(public int $actorId, public int $projectId, public int $fileId) {}
}
