<?php

declare(strict_types=1);

namespace Shared\Api;

/**
 * STAND-IN for the shared core's cursor paginator. Replaced at merge.
 * Keyset pagination over an integer id: `limit` rows after `cursor`.
 */
final class CursorPaginator
{
    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 100;

    /**
     * @param  list<array<string, mixed>>  $rows  fetched with limit+1 rows, each carrying an `id`
     * @return array{data: list<array<string, mixed>>, meta: array{next_cursor: ?string, limit: int}}
     */
    public static function page(array $rows, int $limit): array
    {
        $hasMore = count($rows) > $limit;
        $data = array_slice($rows, 0, $limit);
        $last = $data === [] ? null : end($data);

        return [
            'data' => $data,
            'meta' => ['next_cursor' => $hasMore && $last !== null ? self::encode((int) $last['id']) : null, 'limit' => $limit],
        ];
    }

    public static function limit(mixed $requested): int
    {
        return max(1, min(self::MAX_LIMIT, (int) ($requested ?: self::DEFAULT_LIMIT)));
    }

    public static function encode(int $id): string
    {
        return rtrim(strtr(base64_encode((string) $id), '+/', '-_'), '=');
    }

    public static function decode(?string $cursor): ?int
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);

        return $raw !== false && ctype_digit($raw) ? (int) $raw : null;
    }
}
