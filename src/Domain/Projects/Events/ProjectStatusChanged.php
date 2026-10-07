<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.project.status_changed.v1: the project moved through its lifecycle. */
final class ProjectStatusChanged extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.project.status_changed.v1';
    }

    public function aggregateType(): string
    {
        return 'project';
    }
}
