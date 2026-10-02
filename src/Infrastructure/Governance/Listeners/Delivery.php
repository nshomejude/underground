<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Listeners;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Outbox delivery is at-least-once, so every side effect runs at most once per (listener, event uuid,
 * recipient): the key is remembered after the effect succeeded.
 */
final class Delivery
{
    public static function once(string $listener, string $eventUuid, string|int $recipient, Closure $effect): bool
    {
        $key = "outbox-delivered:{$listener}:{$eventUuid}:{$recipient}";

        if (Cache::has($key)) {
            return false;
        }

        $effect();
        Cache::put($key, 1, now()->addDays(14));

        return true;
    }
}
