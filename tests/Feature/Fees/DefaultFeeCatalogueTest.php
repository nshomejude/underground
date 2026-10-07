<?php

declare(strict_types=1);

namespace Tests\Feature\Fees;

use Database\Seeders\FeeCatalogueSeeder;
use Database\Seeders\MembershipPlanSeeder;
use Database\Seeders\MembershipTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Shared\Money\Money;
use Tests\TestCase;

/** Client decision: 10 000 FCFA registration + 50 000 FCFA/year for every tier; fixed printing prices. */
final class DefaultFeeCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogue(): void
    {
        $this->seed(MembershipTierSeeder::class);
        $this->seed(MembershipPlanSeeder::class);
        $this->seed(FeeCatalogueSeeder::class);
    }

    public function test_every_tier_gets_the_same_registration_and_membership_fee(): void
    {
        $this->seedCatalogue();
        $tiers = DB::table('membership_tiers')->pluck('slug');
        $this->assertCount(6, $tiers);

        foreach ($tiers as $slug) {
            $this->assertSame(10000, (int) DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor'));
            $this->assertSame(50000, (int) DB::table('dues_schedules')->where(['tier_slug' => $slug, 'year' => (int) now()->year])->value('amount_minor'));
        }
    }

    public function test_printing_prices_match_the_client_catalogue(): void
    {
        $this->seedCatalogue();

        $this->assertSame(
            ['card_print' => 5000, 'certificate_print_framed' => 25000, 'certificate_print_security_paper' => 10000],
            DB::table('fee_prices')->orderBy('code')->pluck('amount_minor', 'code')->map(fn ($v) => (int) $v)->all(),
        );
    }

    public function test_seeding_twice_keeps_a_price_staff_have_changed(): void
    {
        $this->seedCatalogue();
        DB::table('tier_fees')->where('tier_slug', 'institutional-partner')->update(['registration_fee_minor' => 15000]);

        $this->seed(FeeCatalogueSeeder::class);

        $this->assertSame(15000, (int) DB::table('tier_fees')->where('tier_slug', 'institutional-partner')->value('registration_fee_minor'));
    }

    public function test_amounts_format_as_fcfa(): void
    {
        $this->assertSame('10 000 FCFA', Money::format(10000));
        $this->assertSame('50 000 FCFA', Money::format(50000));
        $this->assertSame('25 000 FCFA', Money::format(25000));
        $this->assertSame('5 000 FCFA', Money::format(5000));
    }

    public function test_public_plans_page_shows_the_fee_catalogue_and_no_usd(): void
    {
        $this->seedCatalogue();

        $this->get(route('plans.public'))->assertOk()
            ->assertSee('50 000 FCFA')
            ->assertSee('10 000 FCFA one-time registration fee')
            ->assertDontSee('USD');
    }
}
