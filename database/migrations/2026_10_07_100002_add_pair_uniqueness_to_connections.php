<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One connection row per pair of members, whichever of them asked first. */
return new class extends Migration
{
    public function up(): void
    {
        // Remove any reverse duplicates first: keep the older row.
        DB::statement('DELETE FROM connections WHERE id IN (
            SELECT c2.id FROM (SELECT id, requester_id, addressee_id FROM connections) c1
            JOIN (SELECT id, requester_id, addressee_id FROM connections) c2
              ON c1.requester_id = c2.addressee_id AND c1.addressee_id = c2.requester_id AND c1.id < c2.id)');

        // SQLite cannot add STORED columns with ALTER TABLE, but it can index virtual ones.
        $generated = DB::getDriverName() === 'sqlite' ? 'virtualAs' : 'storedAs';

        Schema::table('connections', function (Blueprint $table) use ($generated): void {
            $table->unsignedBigInteger('pair_low')->nullable()
                ->{$generated}('case when requester_id < addressee_id then requester_id else addressee_id end');
            $table->unsignedBigInteger('pair_high')->nullable()
                ->{$generated}('case when requester_id < addressee_id then addressee_id else requester_id end');
            $table->unique(['pair_low', 'pair_high'], 'connections_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::table('connections', function (Blueprint $table): void {
            $table->dropUnique('connections_pair_unique');
            $table->dropColumn(['pair_low', 'pair_high']);
        });
    }
};
