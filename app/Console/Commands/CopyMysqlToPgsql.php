<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One-shot copy of every application table from the old MySQL database
 * (connection "mysql_source", env SOURCE_DB_*) into the already-migrated
 * PostgreSQL database (connection "pgsql"). See docs/runbooks/postgres-cutover.md.
 */
final class CopyMysqlToPgsql extends Command
{
    protected $signature = 'db:copy-from-mysql
        {--chunk=1000 : Rows per insert batch}
        {--only= : Comma-separated list of tables to copy}
        {--force : Copy even when the target already has users}
        {--verify-only : Only compare row counts, copy nothing}';

    protected $description = 'Copy all data from the MySQL source database into PostgreSQL and verify row counts';

    /** Framework/runtime tables that are not worth carrying across. */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    public function handle(): int
    {
        $source = DB::connection('mysql_source');
        $target = DB::connection('pgsql');

        $tables = $this->tables($source);

        if (! $this->option('verify-only')) {
            if (! $this->option('force') && Schema::connection('pgsql')->hasTable('users') && $target->table('users')->exists()) {
                $this->error('Target users table is not empty; re-run with --force to copy anyway.');

                return self::FAILURE;
            }

            $this->copy($source, $target, $tables, max(1, (int) $this->option('chunk')));
        }

        return $this->verify($source, $target, $tables);
    }

    /** @return list<string> */
    private function tables(Connection $source): array
    {
        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $tables = [];
        foreach (Schema::connection('mysql_source')->getTableListing(schema: $source->getDatabaseName(), schemaQualified: false) as $table) {
            if (in_array($table, self::SKIP, true) || ($only !== [] && ! in_array($table, $only, true))) {
                continue;
            }
            if (! Schema::connection('pgsql')->hasTable($table)) {
                $this->warn("Skipping {$table}: not in the PostgreSQL schema.");

                continue;
            }
            $tables[] = $table;
        }

        return $this->inDependencyOrder($tables);
    }

    /**
     * Parents before children (from the PostgreSQL foreign keys), so the copy also works
     * when foreign key triggers cannot be disabled. Self-references and cycles are ignored.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function inDependencyOrder(array $tables): array
    {
        $parents = array_fill_keys($tables, []);
        foreach (DB::connection('pgsql')->select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS child, c.confrelid::regclass::text AS parent
            FROM pg_constraint c WHERE c.contype = 'f'
            SQL) as $fk) {
            $child = trim($fk->child, '"');
            $parent = trim($fk->parent, '"');
            if ($child !== $parent && isset($parents[$child], $parents[$parent])) {
                $parents[$child][] = $parent;
            }
        }

        $ordered = [];
        $visiting = [];
        $visit = function (string $table) use (&$visit, &$ordered, &$visiting, $parents): void {
            if (isset($ordered[$table]) || isset($visiting[$table])) {
                return;
            }
            $visiting[$table] = true;
            foreach ($parents[$table] as $parent) {
                $visit($parent);
            }
            $ordered[$table] = true;
        };
        foreach ($tables as $table) {
            $visit($table);
        }

        return array_keys($ordered);
    }

    /** @param list<string> $tables */
    private function copy(Connection $source, Connection $target, array $tables, int $chunk): void
    {
        $replica = $this->disableTriggers($target);

        try {
            foreach ($tables as $table) {
                $columns = $this->targetColumns($table);
                $order = $this->orderColumn($table, array_keys($columns));
                $copied = 0;
                $batch = [];

                $query = $source->table($table);
                $rows = $order !== null ? $query->lazyById($chunk, $order) : $query->cursor();

                foreach ($rows as $row) {
                    $batch[] = $this->convert((array) $row, $columns);
                    if (count($batch) >= $chunk) {
                        $target->table($table)->insert($batch);
                        $copied += count($batch);
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    $target->table($table)->insert($batch);
                    $copied += count($batch);
                }

                $this->line(sprintf('  %-40s %d rows', $table, $copied));
            }
        } finally {
            if ($replica) {
                $target->statement('SET session_replication_role = origin');
            }
        }

        $this->resetSequences($target, $tables);
    }

    /** Disable FK triggers for the load; needs superuser. Falls back to whatever order the tables come in. */
    private function disableTriggers(Connection $target): bool
    {
        try {
            $target->statement('SET session_replication_role = replica');

            return true;
        } catch (Throwable) {
            $this->warn('Could not set session_replication_role (needs superuser); foreign keys stay enforced during the copy.');

            return false;
        }
    }

    /** @return array<string, string> writable target column name => type name (generated columns excluded) */
    private function targetColumns(string $table): array
    {
        $columns = [];
        foreach (Schema::connection('pgsql')->getColumns($table) as $column) {
            if (! empty($column['generation'])) {
                continue;
            }
            $columns[$column['name']] = strtolower((string) $column['type_name']);
        }

        return $columns;
    }

    /** @param list<string> $columns */
    private function orderColumn(string $table, array $columns): ?string
    {
        foreach (['id', 'seq'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $columns
     * @return array<string, mixed>
     */
    private function convert(array $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $name => $type) {
            if (! array_key_exists($name, $row)) {
                continue;
            }
            $value = $row[$name];
            if (is_string($value) && str_starts_with($value, '0000-00-00')) {
                $value = null;
            } elseif ($type === 'bool' && $value !== null) {
                $value = (bool) $value;
            }
            $out[$name] = $value;
        }

        return $out;
    }

    /** @param list<string> $tables */
    private function resetSequences(Connection $target, array $tables): void
    {
        foreach ($tables as $table) {
            foreach (['id', 'seq'] as $column) {
                if (! Schema::connection('pgsql')->hasColumn($table, $column)) {
                    continue;
                }
                $sequence = $target->selectOne('SELECT pg_get_serial_sequence(?, ?) AS s', [$table, $column])?->s;
                if ($sequence === null) {
                    continue;
                }
                $target->statement(sprintf(
                    'SELECT setval(%s, COALESCE((SELECT MAX("%s") FROM "%s"), 1), (SELECT MAX("%s") FROM "%s") IS NOT NULL)',
                    $target->getPdo()->quote($sequence), $column, $table, $column, $table,
                ));
            }
        }
    }

    /** @param list<string> $tables */
    private function verify(Connection $source, Connection $target, array $tables): int
    {
        $rows = [];
        $mismatch = false;
        foreach ($tables as $table) {
            $from = $source->table($table)->count();
            $to = $target->table($table)->count();
            $mismatch = $mismatch || $from !== $to;
            $rows[] = [$table, $from, $to, $from === $to ? 'ok' : 'MISMATCH'];
        }

        $this->table(['table', 'mysql', 'pgsql', 'status'], $rows);

        if ($mismatch) {
            $this->error('Row counts differ between MySQL and PostgreSQL.');

            return self::FAILURE;
        }

        $this->info('All row counts match.');

        return self::SUCCESS;
    }
}
