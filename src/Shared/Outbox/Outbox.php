<?php

declare(strict_types=1);

namespace Shared\Outbox;

use Illuminate\Contracts\Events\Dispatcher;
use Shared\Events\DomainEvent;
use Shared\Events\OutboxEventPublished;

/**
 * STAND-IN for the shared core's transactional outbox. The real one writes `outbox_events` rows
 * in the caller's transaction and a relay publishes them later; this one dispatches immediately.
 */
class Outbox
{
    /** @var list<DomainEvent> */
    public array $recorded = [];

    public function __construct(private readonly Dispatcher $events) {}

    public function record(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            $this->recorded[] = $event;
            $this->events->dispatch(new OutboxEventPublished($event));
        }
    }
}
