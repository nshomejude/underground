<?php

declare(strict_types=1);

namespace Shared\Api;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Keyset (cursor) pagination over ONE unique, sortable column (default `id`).
 * Returns the shared envelope: ['data' => [...], 'meta' => ['limit', 'has_more', 'next_cursor']].
 * Cursors are opaque; clients just echo `next_cursor` back as `?cursor=`.
 */
final class CursorPaginator
{
    /**
     * @param  callable|null  $map  per-row transformer
     * @return array{data: list<mixed>, meta: array{limit: int, has_more: bool, next_cursor: ?string}}
     */
    public static function paginate(
        Builder|EloquentBuilder $query,
        ?string $cursor = null,
        ?int $limit = null,
        string $column = 'id',
        bool $descending = false,
        ?callable $map = null,
    ): array {
        $max = (int) config('api.cursor.max_limit', 100);
        $limit = max(1, min($limit ?? (int) config('api.cursor.default_limit', 25), $max));

        $query = clone $query;

        if ($cursor !== null && $cursor !== '') {
            $query->where($column, $descending ? '<' : '>', self::decode($cursor));
        }

        $rows = $query->orderBy($column, $descending ? 'desc' : 'asc')->limit($limit + 1)->get()->values();

        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit);
        $last = $page->last();
        $next = $hasMore && $last !== null ? self::encode(data_get($last, $column)) : null;

        return [
            'data' => $page->map($map ?? static fn (mixed $row): mixed => $row)->all(),
            'meta' => ['limit' => $limit, 'has_more' => $hasMore, 'next_cursor' => $next],
        ];
    }

    public static function encode(mixed $value): string
    {
        return rtrim(strtr(base64_encode(json_encode(['v' => $value], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    public static function decode(string $cursor): mixed
    {
        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data) || ! array_key_exists('v', $data) || ! (is_scalar($data['v']))) {
            throw new InvalidCursor;
        }

        return $data['v'];
    }
}
