<?php

declare(strict_types=1);

namespace Application\Messaging\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Per-user cache of the global unread-message badge. The count is a 3-table
 * subquery that every page render and every 5 s poll used to recompute; it now
 * lives in the cache until a message is sent to the user or the user reads a
 * conversation (both forget it), with a short TTL as a backstop for changes
 * that do not go through those handlers (blocks, closed connections).
 */
final class UnreadCountCache
{
    public const TTL_SECONDS = 60;

    /** @param  Closure(): int  $count */
    public static function remember(int $userId, Closure $count): int
    {
        return (int) Cache::remember(self::key($userId), self::TTL_SECONDS, $count);
    }

    public static function forget(int $userId): void
    {
        Cache::forget(self::key($userId));
    }

    private static function key(int $userId): string
    {
        return 'messaging.unread:'.$userId;
    }
}
