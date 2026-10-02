<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Support;

use Illuminate\Http\Request;
use Shared\Api\CursorPaginator;

/**
 * The only place the Governance/Messaging endpoints touch the core's cursor paginator, so a change of
 * its signature at merge is a one-file fix.
 */
final class Paging
{
    public static function limit(Request $request): int
    {
        return CursorPaginator::limit($request->query('limit'));
    }

    public static function cursor(Request $request): ?int
    {
        return CursorPaginator::decode($request->query('cursor'));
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
                'next_cursor' => $hasMore && $last !== null ? CursorPaginator::encode($last) : null,
                'latest_cursor' => $latestId !== null ? CursorPaginator::encode($latestId) : null,
            ],
        ];
    }
}
