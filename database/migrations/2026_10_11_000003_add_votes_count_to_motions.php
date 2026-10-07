<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * motions.votes_count: maintained by App\Models\Vote (created/deleted), so the member
 * motion lists stop running a correlated count(*) over votes per motion per render.
 * Backfilled here from the votes table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('motions', function (Blueprint $table): void {
            $table->unsignedInteger('votes_count')->default(0);
        });

        DB::statement('UPDATE motions SET votes_count = (SELECT count(*) FROM votes WHERE votes.motion_id = motions.id)');
    }

    public function down(): void
    {
        Schema::table('motions', function (Blueprint $table): void {
            $table->dropColumn('votes_count');
        });
    }
};
