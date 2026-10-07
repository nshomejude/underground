<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.petition.delivered.v1: petition_id, delivered_at */
final class PetitionDelivered extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.petition.delivered.v1';
    }

    public function aggregateType(): string
    {
        return 'petition';
    }
}
