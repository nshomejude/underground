<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Emails compare case-insensitively on PostgreSQL (citext), so the existing
 * unique index on users.email also rejects 'A@x.com' when 'a@x.com' exists.
 * MySQL's default collation and SQLite's NOCASE-free LIKE lookups already
 * behave this way for the app's lowercased writes; no-op on other drivers.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['users', 'membership_applications'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN email TYPE citext");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN email TYPE varchar(255)");
        }
    }
};
