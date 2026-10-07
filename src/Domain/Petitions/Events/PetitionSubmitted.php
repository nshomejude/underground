<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.petition.submitted.v1: petition_id, member_id */
final class PetitionSubmitted extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.petition.submitted.v1';
    }

    public function aggregateType(): string
    {
        return 'petition';
    }
}
