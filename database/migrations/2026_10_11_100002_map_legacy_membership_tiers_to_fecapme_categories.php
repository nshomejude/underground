<?php

declare(strict_types=1);

use Database\Seeders\MembershipPlanSeeder;
use Database\Seeders\MembershipTierSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision: the three inherited tiers are replaced by FECAPME's six
 * membership categories. On a database that still holds the inherited tiers
 * this migration:
 *
 *  - inserts (or refreshes) the six tiers with their certificate titles;
 *  - maps every reference to an inherited slug onto its new tier:
 *      corporate-affiliate -> standard-company
 *      principal-circle    -> institutional-partner
 *      sovereign-partner   -> institutional-partner
 *    (membership_applications.tier_id, membership_plans and their subscriptions /
 *    change requests, dues_schedules, dues_invoices, tier_fees, registration_invoices,
 *    company/directory reads join through tier_id so follow automatically);
 *  - gives every tier the default fees (10 000 FCFA registration, 50 000 FCFA for the
 *    current year) where none are set;
 *  - removes the inherited tier rows.
 *
 * Fresh databases (no inherited tiers) are left alone: MembershipTierSeeder,
 * MembershipPlanSeeder and FeeCatalogueSeeder seed them. Idempotent.
 *
 * down() is a best-effort reversal: the two inherited tiers that merged into
 * institutional-partner cannot be told apart, so it maps standard-company,
 * micro-small-enterprise, startup and cooperative-association back to
 * corporate-affiliate, and institutional-partner and honorary-special back to
 * principal-circle. The sovereign tier comes back empty.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    public const MAP = [
        'corporate-affiliate' => 'standard-company',
        'principal-circle' => 'institutional-partner',
        'sovereign-partner' => 'institutional-partner',
    ];

    /** @var array<string, array{name: string, audience: string, icon: string, position: int}> */
    private const LEGACY = [
        'sovereign-partner' => ['name' => 'Sovereign Partner', 'audience' => 'Heads of state, sovereign wealth funds, and national governments.', 'icon' => 'landmark', 'position' => 1],
        'principal-circle' => ['name' => 'Principal Circle', 'audience' => 'Principals, family offices, and individual investors of consequence.', 'icon' => 'gem', 'position' => 2],
        'corporate-affiliate' => ['name' => 'Corporate Affiliate', 'audience' => 'Corporations and institutions operating across contested markets.', 'icon' => 'building-2', 'position' => 3],
    ];

    /** @var array<string, string> */
    private const REVERSE = [
        'standard-company' => 'corporate-affiliate',
        'micro-small-enterprise' => 'corporate-affiliate',
        'startup' => 'corporate-affiliate',
        'cooperative-association' => 'corporate-affiliate',
        'institutional-partner' => 'principal-circle',
        'honorary-special' => 'principal-circle',
    ];

    public function up(): void
    {
        if (DB::table('membership_tiers')->whereIn('slug', array_keys(self::MAP))->doesntExist()) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();

            foreach (MembershipTierSeeder::tiers() as $tier) {
                DB::table('membership_tiers')->updateOrInsert(['slug' => $tier['slug']], $tier + ['created_at' => $now, 'updated_at' => $now]);
            }

            $this->remap(self::MAP);
            $this->ensurePlans();
            $this->ensureFees();
        });
    }

    public function down(): void
    {
        if (DB::table('membership_tiers')->whereIn('slug', array_keys(self::REVERSE))->doesntExist()) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();

            foreach (self::LEGACY as $slug => $tier) {
                DB::table('membership_tiers')->updateOrInsert(['slug' => $slug], $tier + ['certificate_title' => null, 'self_apply' => true, 'created_at' => $now, 'updated_at' => $now]);
            }

            $this->remap(self::REVERSE);

            foreach (self::LEGACY as $slug => $tier) {
                if (DB::table('membership_plans')->where('slug', $slug)->doesntExist()) {
                    DB::table('membership_plans')->insert([
                        'tier_slug' => $slug, 'slug' => $slug, 'name' => $tier['name'], 'currency' => 'XAF', 'billing_interval' => 'year',
                        'is_active' => true, 'position' => $tier['position'], 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    /**
     * Moves every reference from each source slug to its target slug, then removes the source tier.
     *
     * @param  array<string, string>  $map
     */
    private function remap(array $map): void
    {
        $now = now();

        foreach ($map as $from => $to) {
            $fromId = DB::table('membership_tiers')->where('slug', $from)->value('id');
            $toId = DB::table('membership_tiers')->where('slug', $to)->value('id');

            if ($fromId === null || $toId === null) {
                continue;
            }

            DB::table('membership_applications')->where('tier_id', $fromId)->update(['tier_id' => $toId, 'updated_at' => $now]);

            foreach (['dues_invoices', 'registration_invoices'] as $table) {
                DB::table($table)->where('tier_slug', $from)->update(['tier_slug' => $to]);
            }

            // Unique per tier and year: keep an existing target row, otherwise move the source row.
            foreach (DB::table('dues_schedules')->where('tier_slug', $from)->get() as $schedule) {
                $target = DB::table('dues_schedules')->where('tier_slug', $to)->where('year', $schedule->year)->value('id');
                if ($target === null) {
                    DB::table('dues_schedules')->where('id', $schedule->id)->update(['tier_slug' => $to, 'updated_at' => $now]);
                } else {
                    DB::table('dues_invoices')->where('schedule_id', $schedule->id)->update(['schedule_id' => $target]);
                    DB::table('dues_schedules')->where('id', $schedule->id)->delete();
                }
            }

            // Unique per tier: keep the target's fee row (or move the source's), drop the rest.
            if (DB::table('tier_fees')->where('tier_slug', $to)->exists()) {
                DB::table('tier_fees')->where('tier_slug', $from)->delete();
            } else {
                DB::table('tier_fees')->where('tier_slug', $from)->update(['tier_slug' => $to, 'updated_at' => $now]);
            }

            $this->remapPlans($from, $to);

            DB::table('membership_tiers')->where('id', $fromId)->delete();
        }
    }

    /** Points the source tier's plans (and their subscriptions / requests) at the target tier's plan. */
    private function remapPlans(string $from, string $to): void
    {
        $now = now();
        $target = DB::table('membership_plans')->where('slug', $to)->value('id');

        foreach (DB::table('membership_plans')->where('tier_slug', $from)->orWhere('slug', $from)->get() as $plan) {
            if ($target === null) {
                DB::table('membership_plans')->where('id', $plan->id)->update(['slug' => $to, 'tier_slug' => $to, 'updated_at' => $now]);
                $target = $plan->id;

                continue;
            }

            DB::table('plan_subscriptions')->where('plan_id', $plan->id)->update(['plan_id' => $target]);
            DB::table('plan_change_requests')->where('from_plan_id', $plan->id)->update(['from_plan_id' => $target]);
            DB::table('plan_change_requests')->where('to_plan_id', $plan->id)->update(['to_plan_id' => $target]);
            DB::table('membership_plans')->where('id', $plan->id)->delete();
        }
    }

    /** Plans exist only when the plans were seeded; give every new tier its plan and refresh renamed ones. */
    private function ensurePlans(): void
    {
        if (DB::table('membership_plans')->doesntExist()) {
            return;
        }

        $now = now();

        foreach (MembershipPlanSeeder::plans() as $plan) {
            $row = ['features' => json_encode($plan['features']), 'limits' => json_encode($plan['limits'])] + $plan;
            $existing = DB::table('membership_plans')->where('slug', $plan['slug'])->first();

            if ($existing === null) {
                DB::table('membership_plans')->insert($row + ['created_at' => $now, 'updated_at' => $now]);
            } else {
                // Inherited copy described the old tiers; replace it, keep any staff-set price.
                DB::table('membership_plans')->where('id', $existing->id)->update(array_diff_key($row, array_flip(['price_cents', 'currency', 'billing_interval'])) + ['updated_at' => $now]);
            }
        }
    }

    /** Default fees (config fees.defaults) for every tier that has none yet. */
    private function ensureFees(): void
    {
        $now = now();
        $year = (int) $now->year;
        $registration = (int) config('fees.defaults.registration_fee_minor', 10_000);
        $membership = (int) config('fees.defaults.membership_fee_minor', 50_000);

        foreach (DB::table('membership_tiers')->pluck('slug') as $slug) {
            $current = DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor');
            if ($current === null) {
                DB::table('tier_fees')->insert(['tier_slug' => $slug, 'registration_fee_minor' => $registration, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);
            } elseif ((int) $current === 0) {
                DB::table('tier_fees')->where('tier_slug', $slug)->update(['registration_fee_minor' => $registration, 'updated_at' => $now]);
            }

            DB::table('dues_schedules')->insertOrIgnore([
                'tier_slug' => $slug, 'year' => $year, 'amount_minor' => $membership, 'currency' => 'XAF',
                'due_date' => $now->copy()->endOfYear()->toDateString(), 'grace_days' => 30, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
};
