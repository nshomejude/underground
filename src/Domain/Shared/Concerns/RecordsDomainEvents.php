<?php

declare(strict_types=1);

namespace Domain\Shared\Concerns;

use Closure;
use Shared\Events\DomainEvent;

/**
 * Lets an aggregate record the events its behaviour produces. Events are built
 * lazily, when released, so they can carry the identifier the repository
 * assigned while saving a brand-new aggregate.
 */
trait RecordsDomainEvents
{
    /** @var list<Closure(): DomainEvent> */
    private array $recordedEvents = [];

    /** @param Closure(): DomainEvent $factory */
    protected function recordThat(Closure $factory): void
    {
        $this->recordedEvents[] = $factory;
    }

    /** @return list<DomainEvent> */
    public function releaseEvents(): array
    {
        $events = array_map(static fn (Closure $factory): DomainEvent => $factory(), $this->recordedEvents);
        $this->recordedEvents = [];

        return $events;
    }
}
