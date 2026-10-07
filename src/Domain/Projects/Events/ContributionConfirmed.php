<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.contribution.confirmed.v1: a contribution was confirmed by its payment (or recorded manually). */
final class ContributionConfirmed extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.contribution.confirmed.v1';
    }

    public function aggregateType(): string
    {
        return 'contribution';
    }
}
