<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.petition.closed.v1: petition_id, signatures (int), outcome */
final class PetitionClosed extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.petition.closed.v1';
    }

    public function aggregateType(): string
    {
        return 'petition';
    }
}
