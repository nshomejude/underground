<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

use Shared\Events\BaseDomainEvent;

/** Base for Governance events: immutable, versioned type name, additive-only payload. */
abstract class GovernanceEvent extends BaseDomainEvent
{
    public function __construct()
    {
        if (method_exists(parent::class, '__construct')) {
            parent::__construct();
        }
    }

    public function aggregateType(): string
    {
        return 'motion';
    }
}
