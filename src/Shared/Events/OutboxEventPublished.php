<?php

declare(strict_types=1);

namespace Shared\Events;

use Shared\Outbox\StoredEvent;

/**
 * Laravel event dispatched by outbox:relay for every outbox row. Register queued
 * listeners for it (Event::listen) and filter on $event->event->type().
 * Delivery is at-least-once: listeners must be idempotent on $event->event->uuid().
 */
final class OutboxEventPublished
{
    public function __construct(public readonly StoredEvent $event) {}
}
