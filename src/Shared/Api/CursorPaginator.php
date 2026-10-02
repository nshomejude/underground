<?php

declare(strict_types=1);

namespace Shared\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * STAND-IN for the shared core's cursor paginator. Keyset pagination over a
 * monotonic column; the cursor is the opaque base64 of the last value seen.
 * Replaced by the core's version at merge (callers go through a single adapter).
 */
final class CursorPaginator
{
    /**
     * @param  Builder<*>  $query
     * @return array{items: Collection<int, mixed>, next_cursor: ?string}
     */
    public static function paginate(Builder $query, ?string $cursor, int $limit, string $column = 'id'): array
    {
        $limit = max(1, min(100, $limit));
        $after = $cursor !== null ? base64_decode($cursor, true) : false;

        if ($after !== false && $after !== '' && ctype_digit($after)) {
            $query->where($column, '<', (int) $after);
        }

        $rows = $query->orderByDesc($column)->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $items = $rows->take($limit)->values();
        $last = $items->last();
        $attribute = last(explode('.', $column));
        $next = $hasMore && $last !== null ? base64_encode((string) data_get($last, $attribute)) : null;

        return ['items' => $items, 'next_cursor' => $next];
    }
}
