<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use Database\Seeders\FeeCatalogueSeeder;
use Database\Seeders\MembershipPlanSeeder;
use Database\Seeders\MembershipTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/** The public "Adhésion" section: overview (/adhesion) and member benefits (/adhesion/avantages). */
final class AdhesionPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(MembershipTierSeeder::class);
        $this->seed(MembershipPlanSeeder::class);
        $this->seed(FeeCatalogueSeeder::class);
    }

    public function test_overview_renders_in_french(): void
    {
        $this->get('/adhesion?lang=fr')->assertOk()
            ->assertSee('Adhésion à la FECAPME')
            ->assertSee('Pourquoi devenir membre ?')
            ->assertSee('Processus d’adhésion')
            ->assertSee('Faites partie du changement');
    }

    public function test_overview_renders_in_english(): void
    {
        $this->get('/adhesion?lang=en')->assertOk()
            ->assertSee('Join FECAPME')
            ->assertSee('Why become a member?')
            ->assertSee('Membership process');
    }

    public function test_overview_lists_the_self_apply_tiers_with_catalogue_fees_and_not_honorary(): void
    {
        $response = $this->get('/adhesion?lang=en')->assertOk();

        foreach (['micro-small-enterprise', 'startup', 'standard-company', 'cooperative-association', 'institutional-partner'] as $slug) {
            $response->assertSee(route('membership.apply', ['tier' => $slug]), false);
        }
        $response->assertDontSee(route('membership.apply', ['tier' => 'honorary-special']), false)
            ->assertDontSee('Honorary');

        $html = str_replace(["\u{202F}", "\u{00A0}"], ' ', $response->getContent());
        $this->assertSame(5, substr_count($html, '50 000 FCFA'));
        $this->assertSame(5, substr_count($html, '10 000 FCFA'));
    }

    public function test_benefits_page_renders_in_both_languages(): void
    {
        $this->get('/adhesion/avantages?lang=fr')->assertOk()
            ->assertSee('Les avantages de l’adhésion')
            ->assertSee('Nos avantages')
            ->assertSee('Des résultats concrets pour nos membres')
            ->assertSee('images/fx/adhesion/representation.webp', false);

        $this->get('/adhesion/avantages?lang=en')->assertOk()
            ->assertSee('The benefits of membership')
            ->assertSee('Real results for our members');
    }

    public function test_sidebar_links_resolve_and_the_active_item_is_marked(): void
    {
        $html = $this->get('/adhesion/avantages?lang=en')->assertOk()->getContent();

        preg_match('#<nav class="fx-adhesion-subnav".*?</nav>#s', $html, $nav);
        $this->assertNotEmpty($nav);
        preg_match_all('#href="([^"]+)"#', $nav[0], $links);
        $this->assertCount(11, $links[1]);
        $this->assertStringContainsString('aria-current="page"', $nav[0]);

        foreach (array_unique(array_map(fn (string $u): string => strtok(html_entity_decode($u), '#'), $links[1])) as $url) {
            $status = $this->get($url)->status();
            $this->assertTrue(in_array($status, [200, 302], true), "$url answered $status");
        }
    }

    public function test_membership_routes_keep_working(): void
    {
        $this->get('/membership')->assertOk();
        $this->get('/membership/apply/startup')->assertOk();
        $this->get('/membership/apply/honorary-special')->assertNotFound();
    }

    public function test_adhesion_keys_match_between_locales(): void
    {
        $fr = array_keys(Arr::dot(require lang_path('fr/adhesion.php')));
        $en = array_keys(Arr::dot(require lang_path('en/adhesion.php')));
        $this->assertSame($en, $fr);
    }
}
