<?php

declare(strict_types=1);

namespace Shared\Events;

/**
 * STAND-IN: the Laravel event the core's relay dispatches for each stored outbox row.
 * Carries the stored event (a DomainEvent, or a row object/array exposing the same fields).
 */
class OutboxEventPublished
{
    public function __construct(public readonly mixed $event) {}
}
