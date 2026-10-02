<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Support;

use Illuminate\Http\Request;
use Shared\Api\CursorPaginator;

/**
 * Cursor plumbing for the Governance/Messaging endpoints, over the core's opaque cursor encoding.
 * Handlers fetch their own pages (they apply visibility rules), so only encode/decode is shared.
 */
final class Paging
{
    public static function limit(Request $request): int
    {
        return max(1, min((int) config('api.cursor.max_limit', 100), (int) ($request->query('limit') ?: config('api.cursor.default_limit', 25))));
    }

    public static function cursor(Request $request): ?int
    {
        $cursor = $request->query('cursor');

        return is_string($cursor) && $cursor !== '' ? (int) CursorPaginator::decode($cursor) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $items  each with an integer `id`
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public static function envelope(array $items, int $limit, bool $hasMore, ?int $latestId = null): array
    {
        $last = $items === [] ? null : (int) end($items)['id'];

        return [
            'data' => $items,
            'meta' => [
                'limit' => $limit,
                'has_more' => $hasMore,
                'next_cursor' => $hasMore && $last !== null ? CursorPaginator::encode($last) : null,
            ] + ($latestId !== null ? ['latest_cursor' => CursorPaginator::encode($latestId)] : []),
        ];
    }
}
