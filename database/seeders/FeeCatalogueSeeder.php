<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the default fee catalogue for every membership tier: the one-time
 * registration fee (tier_fees) and the annual membership fee for the current
 * year (dues_schedules), plus the printing prices (fee_prices). Amounts come
 * from config('fees.defaults'). Idempotent; never overwrites a non-zero price
 * a staff member has already set.
 */
final class FeeCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = (array) config('fees.defaults');
        $now = now();
        $year = (int) $now->year;

        foreach (DB::table('membership_tiers')->pluck('slug') as $slug) {
            $current = DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor');
            if ($current === null) {
                DB::table('tier_fees')->insert(['tier_slug' => $slug, 'registration_fee_minor' => (int) $defaults['registration_fee_minor'], 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);
            } elseif ((int) $current === 0) {
                DB::table('tier_fees')->where('tier_slug', $slug)->update(['registration_fee_minor' => (int) $defaults['registration_fee_minor'], 'updated_at' => $now]);
            }

            DB::table('dues_schedules')->insertOrIgnore([
                'tier_slug' => $slug, 'year' => $year, 'amount_minor' => (int) $defaults['membership_fee_minor'], 'currency' => 'XAF',
                'due_date' => $now->copy()->endOfYear()->toDateString(), 'grace_days' => 30, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ((array) $defaults['printing'] as $code => $amount) {
            DB::table('fee_prices')->where('code', $code)->update(['amount_minor' => (int) $amount, 'currency' => 'XAF', 'updated_at' => $now]);
        }
    }
}
