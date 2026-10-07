<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigram (pg_trgm) GIN indexes so the case-insensitive '%term%' searches
 * (ILIKE on PostgreSQL) can use an index. PostgreSQL only; no-op elsewhere.
 */
return new class extends Migration
{
    /** CREATE INDEX CONCURRENTLY cannot run inside a transaction. */
    public $withinTransaction = false;

    /** @var array<string, array<int, string>> */
    private array $columns = [
        'member_profiles' => ['display_name', 'headline', 'organisation_name'],
        // users.email becomes citext (gin_trgm_ops does not accept it), so only the name is indexed here.
        'users' => ['name'],
        'motions' => ['title'],
        'identity_verifications' => ['full_name_on_document'],
        'company_verifications' => ['company_name', 'registration_number'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement(sprintf(
                    'CREATE INDEX CONCURRENTLY IF NOT EXISTS %1$s_%2$s_trgm ON %1$s USING gin (%2$s gin_trgm_ops)',
                    $table,
                    $column,
                ));
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement(sprintf('DROP INDEX CONCURRENTLY IF EXISTS %s_%s_trgm', $table, $column));
            }
        }
    }
};
