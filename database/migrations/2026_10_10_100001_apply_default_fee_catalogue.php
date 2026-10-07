<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision: every tier pays a 10 000 FCFA registration fee and a
 * 50 000 FCFA annual membership fee. Brings existing databases in line:
 * fills unset (zero/missing) registration fees, adds the current year's
 * dues schedule where none exists, and pins the printing prices.
 * Fresh databases get the same through FeeCatalogueSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $year = (int) $now->year;

        foreach (DB::table('membership_tiers')->pluck('slug') as $slug) {
            $current = DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor');
            if ($current === null) {
                DB::table('tier_fees')->insert(['tier_slug' => $slug, 'registration_fee_minor' => 10_000, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);
            } elseif ((int) $current === 0) {
                DB::table('tier_fees')->where('tier_slug', $slug)->update(['registration_fee_minor' => 10_000, 'updated_at' => $now]);
            }

            DB::table('dues_schedules')->insertOrIgnore([
                'tier_slug' => $slug, 'year' => $year, 'amount_minor' => 50_000, 'currency' => 'XAF',
                'due_date' => $now->copy()->endOfYear()->toDateString(), 'grace_days' => 30, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach (['certificate_print_security_paper' => 10_000, 'certificate_print_framed' => 25_000, 'card_print' => 5_000] as $code => $amount) {
            DB::table('fee_prices')->where('code', $code)->update(['amount_minor' => $amount, 'currency' => 'XAF', 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Data-only defaults; nothing to undo structurally.
    }
};
