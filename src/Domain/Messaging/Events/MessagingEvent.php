<?php

declare(strict_types=1);

namespace Domain\Messaging\Events;

use Shared\Events\BaseDomainEvent;

/** Base for Messaging events: immutable, versioned type name, additive-only payload. */
abstract class MessagingEvent extends BaseDomainEvent
{
    public function __construct()
    {
        if (method_exists(parent::class, '__construct')) {
            parent::__construct();
        }
    }
}
