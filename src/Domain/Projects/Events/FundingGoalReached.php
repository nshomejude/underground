<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.project.funding_goal_reached.v1: confirmed contributions reached the funding goal. */
final class FundingGoalReached extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.project.funding_goal_reached.v1';
    }

    public function aggregateType(): string
    {
        return 'project';
    }
}
