<?php

declare(strict_types=1);

namespace Shared\Persistence;

use Illuminate\Support\Facades\DB;

final class CaseInsensitiveLike
{
    /** 'ilike' on PostgreSQL; 'like' elsewhere (MySQL/SQLite LIKE is already case-insensitive for ASCII). */
    public static function operator(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
