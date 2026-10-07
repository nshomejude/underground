<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Lists single-column foreign keys with no index leading on that column (PostgreSQL only). */
final class MissingForeignKeyIndexes extends Command
{
    protected $signature = 'db:missing-fk-indexes';

    protected $description = 'List foreign key columns that have no supporting index (PostgreSQL)';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->warn('This check only runs on PostgreSQL.');

            return self::SUCCESS;
        }

        $rows = DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            WHERE c.contype = 'f' AND array_length(c.conkey, 1) = 1
              AND NOT EXISTS (
                SELECT 1 FROM pg_index i
                WHERE i.indrelid = c.conrelid AND i.indkey[0] = c.conkey[1])
            ORDER BY 1, 2
            SQL);

        if ($rows === []) {
            $this->info('Every foreign key column is indexed.');

            return self::SUCCESS;
        }

        $this->table(['table', 'column'], array_map(fn ($r) => [$r->table_name, $r->column_name], $rows));

        return self::FAILURE;
    }
}
