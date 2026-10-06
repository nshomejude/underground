<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** At most one pending plan change request per member, enforced by the database. */
return new class extends Migration
{
    public function up(): void
    {
        // Keep each member's newest pending request; older duplicates become withdrawn.
        $newest = DB::table('plan_change_requests')->where('status', 'pending')
            ->groupBy('user_id')->havingRaw('count(*) > 1')
            ->selectRaw('user_id, max(id) as keep_id')->get();

        foreach ($newest as $row) {
            DB::table('plan_change_requests')->where('user_id', $row->user_id)
                ->where('status', 'pending')->where('id', '<>', $row->keep_id)
                ->update(['status' => 'withdrawn', 'updated_at' => now()]);
        }

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX plan_change_requests_one_pending ON plan_change_requests (user_id) WHERE status = 'pending'");

            return;
        }

        // MySQL has no partial indexes: a generated column that is NULL unless pending.
        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('pending_user_id')->nullable()
                ->storedAs("case when status = 'pending' then user_id end");
            $table->unique('pending_user_id', 'plan_change_requests_one_pending');
        });
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX plan_change_requests_one_pending');

            return;
        }

        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->dropUnique('plan_change_requests_one_pending');
            $table->dropColumn('pending_user_id');
        });
    }
};
