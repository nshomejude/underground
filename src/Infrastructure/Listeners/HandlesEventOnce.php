<?php

declare(strict_types=1);

namespace Infrastructure\Listeners;

use Closure;
use Illuminate\Support\Facades\Cache;
use Shared\Events\DomainEvent;

/**
 * Outbox delivery is at-least-once, so a listener may see the same event twice.
 * Wrapping the side effect in once() keys it on the event uuid (per listener)
 * and makes a redelivery a no-op. The key is written after the work succeeds,
 * so a failed attempt is retried rather than lost.
 */
trait HandlesEventOnce
{
    /** @param Closure(): void $work */
    protected function once(DomainEvent $event, Closure $work): void
    {
        $key = 'event-handled:'.static::class.':'.$event->uuid();

        if (Cache::has($key)) {
            return;
        }

        $work();

        Cache::put($key, true, now()->addDays(7));
    }
}
