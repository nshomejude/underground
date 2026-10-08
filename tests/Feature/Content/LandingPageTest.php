<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\StartSession;
use Infrastructure\Companies\Models\Company;
use Tests\TestCase;

final class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_renders_the_hero_missions_services_and_programmes(): void
    {
        $this->seed();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Strengthening Cameroonian businesses.');
        $response->assertSee('Building a more competitive economy.');
        $response->assertSee('What FECAPME does');
        $response->assertSee('FECAPME Accounting');
        $response->assertSee('Membership benefits');
        $response->assertSee('Concrete programmes for SMEs');
        $response->assertSee(route('membership.index'), false);
        $response->assertSee(route('projects'), false);
    }

    public function test_home_stats_come_from_config(): void
    {
        config(['fecapme.stats' => [['key' => 'members', 'value' => '9 999+', 'icon' => 'users']]]);

        $this->get('/')->assertOk()->assertSee('9 999+')->assertSee('Member companies');
    }

    public function test_home_directory_lists_only_listed_companies(): void
    {
        Company::query()->create(['slug' => 'listed-co', 'legal_name' => 'Listed Co SARL', 'status' => 'active', 'region' => 'littoral', 'city' => 'Douala']);
        Company::query()->create(['slug' => 'hidden-co', 'legal_name' => 'Hidden Prospect SA', 'status' => 'prospect']);

        $this->get('/')->assertOk()
            ->assertSee('Listed Co SARL')
            ->assertSee('Littoral, Douala')
            ->assertDontSee('Hidden Prospect SA');
    }

    public function test_home_renders_in_french(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');
        $this->withoutMiddleware(StartSession::class);

        $html = view('welcome', [
            'stats' => config('fecapme.stats'),
            'companies' => [],
            'sectors' => [],
            'regions' => [],
            'links' => array_fill_keys(['join', 'directory', 'verify', 'about', 'benefits', 'programmes', 'digital', 'accounting', 'erp', 'portal'], '/'),
        ])->render();

        $this->assertStringContainsString('Renforcer les entreprises camerounaises.', $html);
        $this->assertStringContainsString('Ce que fait la FECAPME', $html);
        $this->assertStringContainsString('Entreprises membres', $html);
    }
}
