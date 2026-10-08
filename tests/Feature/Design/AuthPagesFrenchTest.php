<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Illuminate\Support\Arr;
use Tests\TestCase;

class AuthPagesFrenchTest extends TestCase
{
    public function test_login_page_renders_in_french(): void
    {
        $this->get('/login?lang=fr')
            ->assertOk()
            ->assertSee('Se connecter')
            ->assertSee('Mot de passe oublié ?')
            ->assertSee('Rester connecté');
    }

    public function test_login_page_stays_english_by_default_in_tests(): void
    {
        $this->get('/login')->assertOk()->assertSee('Keep me signed in');
    }

    public function test_forgot_password_page_renders_in_french(): void
    {
        $this->get('/forgot-password?lang=fr')->assertOk()->assertSee('Envoyer le lien');
    }

    public function test_auth_page_keys_match_between_locales(): void
    {
        $fr = array_keys(Arr::dot(require lang_path('fr/auth_pages.php')));
        $en = array_keys(Arr::dot(require lang_path('en/auth_pages.php')));
        $this->assertSame($en, $fr);
    }

    public function test_lang_missing_command_runs(): void
    {
        $this->artisan('lang:missing', ['--path' => 'auth', '--keys' => true, '--strict' => true])->assertSuccessful();
    }
}
