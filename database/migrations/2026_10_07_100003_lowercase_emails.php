<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Emails are stored lowercased from now on (model mutators), so lookups and
 * joins can use plain equality and the email indexes. Refuses to run if two
 * accounts differ only by case: those need a human decision first.
 */
return new class extends Migration
{
    public function up(): void
    {
        $collisions = DB::table('users')
            ->selectRaw('LOWER(email) as normalised, COUNT(*) as n')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('normalised');

        if ($collisions->isNotEmpty()) {
            throw new RuntimeException('Cannot lowercase users.email: accounts differ only by case for '.$collisions->implode(', ').'. Merge or rename them first.');
        }

        DB::table('users')->whereRaw('email <> LOWER(email)')->update(['email' => DB::raw('LOWER(email)')]);
        DB::table('membership_applications')->whereRaw('email <> LOWER(email)')->update(['email' => DB::raw('LOWER(email)')]);
    }

    public function down(): void
    {
        // Lowercasing is not reversible; the original casing is not kept.
    }
};
