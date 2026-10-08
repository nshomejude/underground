<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_renders_header_mega_menu_drawer_and_footer(): void
    {
        $response = $this->get('/about');

        $response->assertOk()
            ->assertSee('data-fx-header', false)
            ->assertSee('id="fx-mega-about"', false)
            ->assertSee('id="mobile-drawer"', false)
            ->assertSee('fx-footer', false)
            ->assertSee('href="#main"', false)
            ->assertSee(asset('images/brand/apple-touch-icon.png'), false)
            ->assertSee('Become a member');
    }

    public function test_shell_strings_are_french_when_locale_is_fr(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');

        $this->get('/about')
            ->assertOk()
            ->assertSee('Devenir membre')
            ->assertSee('Vérifier une adhésion')
            ->assertSee('Annuaire des membres')
            ->assertSee('Programmes &amp; services', false);
    }
}
