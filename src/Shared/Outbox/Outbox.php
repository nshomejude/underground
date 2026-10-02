<?php

declare(strict_types=1);

namespace Shared\Outbox;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Shared\Events\DomainEvent;

/**
 * STAND-IN for the shared core's transactional outbox (same path and signature
 * as the contract). It has no table: after the surrounding transaction commits
 * it hands each event to Laravel's dispatcher, so listeners registered with
 * Event::listen(EventClass, Listener) run. The core's real outbox + relay
 * replaces this and must deliver the same event objects to the same listeners.
 */
class Outbox
{
    public function record(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            DB::afterCommit(static fn () => Event::dispatch($event));
        }
    }
}
