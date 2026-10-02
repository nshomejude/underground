<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

use Shared\Events\BaseDomainEvent;

/** Base for Governance events: immutable, versioned type name, additive-only payload. */
abstract class GovernanceEvent extends BaseDomainEvent
{
    public function aggregateType(): string
    {
        return 'motion';
    }
}
