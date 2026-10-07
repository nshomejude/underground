<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL (unlike MySQL) does not index foreign key columns automatically.
 * These are the columns `php artisan db:missing-fk-indexes` reported; the
 * hasIndex guard keeps this a no-op where an index already exists.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private array $columns = [
        'company_verifications' => ['user_id', 'reviewed_by'],
        'identity_verifications' => ['user_id', 'reviewed_by'],
        'connections' => ['blocked_by'],
        'membership_applications' => ['tier_id'],
        'messages' => ['sender_id', 'reported_by'],
        'motion_events' => ['motion_id', 'user_id'],
        'motions' => ['created_by'],
        'plan_change_requests' => ['user_id', 'from_plan_id', 'to_plan_id', 'reviewed_by'],
        'verification_events' => ['actor_id'],
        'votes' => ['user_id'],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $missing = array_values(array_filter(
                $columns,
                fn (string $column): bool => Schema::hasColumn($table, $column) && ! Schema::hasIndex($table, [$column]),
            ));
            if ($missing === []) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($missing): void {
                foreach ($missing as $column) {
                    $t->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                $name = "{$table}_{$column}_index";
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
