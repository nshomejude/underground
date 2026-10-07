<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The directory filters these profile arrays with whereJsonContains, which is
 * `@>` on PostgreSQL; jsonb + GIN makes that index-backed. PostgreSQL only.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $columns = ['languages', 'sectors', 'supply_chain_roles'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->columns as $column) {
            DB::statement("ALTER TABLE member_profiles ALTER COLUMN {$column} TYPE jsonb USING {$column}::jsonb");
            DB::statement("CREATE INDEX IF NOT EXISTS member_profiles_{$column}_gin ON member_profiles USING gin ({$column} jsonb_path_ops)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->columns as $column) {
            DB::statement("DROP INDEX IF EXISTS member_profiles_{$column}_gin");
            DB::statement("ALTER TABLE member_profiles ALTER COLUMN {$column} TYPE json USING {$column}::json");
        }
    }
};
