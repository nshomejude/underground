<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.petition.rejected.v1: petition_id, member_id, reason */
final class PetitionRejected extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.petition.rejected.v1';
    }

    public function aggregateType(): string
    {
        return 'petition';
    }
}
