<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.signature.revoked.v1: petition_id, member_id */
final class SignatureRevoked extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.signature.revoked.v1';
    }

    public function aggregateType(): string
    {
        return 'petition';
    }
}
