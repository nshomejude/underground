<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.project.funding_changed.v1: an admin changed goal, dates, region or visibility. */
final class ProjectFundingChanged extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.project.funding_changed.v1';
    }

    public function aggregateType(): string
    {
        return 'project';
    }
}
