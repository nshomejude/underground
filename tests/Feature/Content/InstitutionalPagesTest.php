<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use Database\Seeders\MembershipTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InstitutionalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MembershipTierSeeder::class);
    }

    public function test_governance_page_renders(): void
    {
        $this->get(route('pages.governance'))
            ->assertOk()
            ->assertSee('National executive bureau')
            ->assertSee('id="comites"', false);
    }

    public function test_regions_page_lists_the_ten_regions_with_an_accessible_map(): void
    {
        $response = $this->get(route('pages.regions'))->assertOk();

        $response->assertSee('role="img"', false)->assertSee('<title id="fx-map-title">', false);
        foreach (['Adamawa', 'Centre', 'East', 'Far North', 'Littoral', 'North', 'Northwest', 'South', 'Southwest', 'West'] as $region) {
            $response->assertSee($region);
        }
        $this->assertSame(10, substr_count($response->getContent(), 'id="region-'));
    }

    public function test_documents_and_faq_pages_render(): void
    {
        $this->get(route('pages.documents'))->assertOk()->assertSee('Statutes')->assertSee('Internal rules');
        $this->get(route('pages.faq'))->assertOk()->assertSee('Who can join FECAPME?');
    }

    public function test_a_propos_redirects_to_the_about_hub(): void
    {
        $this->get('/a-propos')->assertRedirect('/about');
    }

    public function test_membership_page_shows_the_fee_catalogue(): void
    {
        $this->get(route('membership.index'))
            ->assertOk()
            ->assertSee('Registration fee')
            ->assertSee("10\u{202F}000", false)
            ->assertSee("50\u{202F}000", false);
    }

    public function test_pages_render_in_french(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');
        config(['app.locale' => 'fr']);

        $this->get(route('about'))->assertOk()->assertSee('Qui sommes-nous ?');
        $this->get(route('pages.governance'))->assertOk()->assertSee('Bureau exécutif national');
        $this->get(route('pages.regions'))->assertOk()->assertSee('Extrême-Nord')->assertSee('Chef-lieu');
        $this->get(route('membership.index'))->assertOk()->assertSee('Frais d’inscription');
    }
}
