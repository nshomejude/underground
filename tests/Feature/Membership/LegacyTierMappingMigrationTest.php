<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The data migration that maps the inherited tiers onto FECAPME's six categories. */
final class LegacyTierMappingMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_10_11_100002_map_legacy_membership_tiers_to_fecapme_categories.php');
    }

    /** Builds a database as it looked before the client decision. */
    private function legacyData(): array
    {
        $now = now();
        $year = (int) $now->year;
        $ids = [];

        foreach (['sovereign-partner' => 'Sovereign Partner', 'principal-circle' => 'Principal Circle', 'corporate-affiliate' => 'Corporate Affiliate'] as $slug => $name) {
            $ids[$slug] = DB::table('membership_tiers')->insertGetId(['slug' => $slug, 'name' => $name, 'audience' => 'Legacy', 'icon' => 'gem', 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('tier_fees')->insert(['tier_slug' => $slug, 'registration_fee_minor' => 10_000, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('dues_schedules')->insert(['tier_slug' => $slug, 'year' => $year, 'amount_minor' => 50_000, 'currency' => 'XAF', 'due_date' => $now->copy()->endOfYear()->toDateString(), 'grace_days' => 30, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('membership_plans')->insert(['slug' => $slug, 'tier_slug' => $slug, 'name' => $name, 'currency' => 'XAF', 'billing_interval' => 'year', 'is_active' => true, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (['sovereign-partner' => 'SOV-2026-AAAAAA', 'principal-circle' => 'PRC-2026-BBBBBB', 'corporate-affiliate' => 'CAF-2026-CCCCCC'] as $slug => $reference) {
            DB::table('membership_applications')->insert([
                'reference' => $reference, 'tier_id' => $ids[$slug], 'applicant_name' => 'A B', 'email' => strtolower($reference).'@example.com',
                'statement' => 'Legacy application.', 'status' => 'approved', 'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $user = User::factory()->create();
        $sovereignPlan = DB::table('membership_plans')->where('slug', 'sovereign-partner')->value('id');
        DB::table('plan_subscriptions')->insert(['user_id' => $user->id, 'plan_id' => $sovereignPlan, 'status' => 'active', 'amount_minor' => 1, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);

        return ['year' => $year];
    }

    private function tierOf(string $reference): string
    {
        return (string) DB::table('membership_applications as a')->join('membership_tiers as t', 't.id', '=', 'a.tier_id')->where('a.reference', $reference)->value('t.slug');
    }

    public function test_it_maps_legacy_slugs_everywhere_and_is_idempotent(): void
    {
        ['year' => $year] = $this->legacyData();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('institutional-partner', $this->tierOf('SOV-2026-AAAAAA'));
        $this->assertSame('institutional-partner', $this->tierOf('PRC-2026-BBBBBB'));
        $this->assertSame('standard-company', $this->tierOf('CAF-2026-CCCCCC'));

        $legacy = ['sovereign-partner', 'principal-circle', 'corporate-affiliate'];
        $this->assertSame(0, DB::table('membership_tiers')->whereIn('slug', $legacy)->count());
        $this->assertSame(6, DB::table('membership_tiers')->count());
        $this->assertSame('Honorary/Special Membership Certificate', DB::table('membership_tiers')->where('slug', 'honorary-special')->value('certificate_title'));

        foreach (['membership_plans', 'tier_fees', 'dues_schedules'] as $table) {
            $this->assertSame(0, DB::table($table)->whereIn('tier_slug', $legacy)->count(), $table);
        }

        $this->assertSame(6, DB::table('membership_plans')->count());
        $institutionalPlan = DB::table('membership_plans')->where('slug', 'institutional-partner')->value('id');
        $this->assertSame((int) $institutionalPlan, (int) DB::table('plan_subscriptions')->value('plan_id'));

        foreach (DB::table('membership_tiers')->pluck('slug') as $slug) {
            $this->assertSame(10000, (int) DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor'), $slug);
            $this->assertSame(50000, (int) DB::table('dues_schedules')->where(['tier_slug' => $slug, 'year' => $year])->value('amount_minor'), $slug);
        }
    }

    public function test_down_restores_the_legacy_tiers_as_far_as_possible(): void
    {
        $this->legacyData();
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame('principal-circle', $this->tierOf('SOV-2026-AAAAAA'));
        $this->assertSame('corporate-affiliate', $this->tierOf('CAF-2026-CCCCCC'));
        $this->assertSame(0, DB::table('membership_tiers')->where('slug', 'honorary-special')->count());
    }

    public function test_a_fresh_database_is_left_to_the_seeders(): void
    {
        $this->migration()->up();

        $this->assertSame(0, DB::table('membership_tiers')->count());
    }
}
