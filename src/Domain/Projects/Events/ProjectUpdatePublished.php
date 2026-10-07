<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.update.published.v1: a progress update or report was published. */
final class ProjectUpdatePublished extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.update.published.v1';
    }

    public function aggregateType(): string
    {
        return 'project_update';
    }
}
