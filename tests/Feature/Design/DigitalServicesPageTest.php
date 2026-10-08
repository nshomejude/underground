<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class DigitalServicesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_configured_service_points_to_a_registered_route(): void
    {
        $services = config('digital_services.services');
        $this->assertCount(9, $services);
        foreach ($services as $s) {
            $this->assertTrue(Route::has($s['route']), $s['route'].' is not a registered route');
            $this->assertContains($s['category'], config('digital_services.categories'));
        }
    }

    public function test_page_renders_nine_cards_filters_and_cta(): void
    {
        $response = $this->get(route('services.digital'))->assertOk()
            ->assertSee('Digital services')->assertSee('All services')->assertSee('Advice &amp; support', false)
            ->assertSee('Become a member')->assertSee('data-testid="services-count">9<', false);

        $html = $response->getContent();
        $this->assertSame(9, substr_count($html, 'class="fx-svc-card"'));
        foreach (config('digital_services.services') as $s) {
            $response->assertSee('href="'.route($s['route']).'"', false);
        }
    }

    public function test_page_in_french(): void
    {
        app()->setLocale('fr');

        $this->get(route('services.digital').'?lang=fr')->assertOk()
            ->assertSee('Services numériques')->assertSee('Tous les services')->assertSee('Accéder au service')
            ->assertSee('Accédez à tous nos services numériques');
    }
}
