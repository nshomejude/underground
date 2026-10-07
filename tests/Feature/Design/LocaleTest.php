<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_in_english_but_app_default_is_french(): void
    {
        $this->assertSame('en', config('app.locale'));
        $config = file_get_contents(base_path('config/app.php'));
        $this->assertStringContainsString("env('APP_LOCALE', 'fr')", $config);
    }

    public function test_lang_query_switches_and_persists(): void
    {
        $this->get('/login?lang=fr')
            ->assertOk()
            ->assertSee('<html lang="fr"', false)
            ->assertSessionHas(SetLocale::SESSION_KEY, 'fr')
            ->assertCookie(SetLocale::COOKIE, 'fr');

        $this->get('/login')->assertSee('<html lang="fr"', false);
    }

    public function test_unsupported_lang_is_ignored(): void
    {
        $this->get('/login?lang=de')->assertOk()->assertSee('<html lang="en"', false);
    }

    public function test_accept_language_fallback(): void
    {
        $this->withHeader('Accept-Language', 'fr-CM,fr;q=0.9,en;q=0.8')
            ->get('/login')->assertSee('<html lang="fr"', false);
    }

    public function test_switch_route_requires_post_and_saves_user_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('locale.switch'), ['locale' => 'fr', 'redirect' => '/about'])
            ->assertRedirect('/about')
            ->assertSessionHas(SetLocale::SESSION_KEY, 'fr');

        $this->assertSame('fr', $user->fresh()->locale);
        $this->get(route('locale.switch'))->assertStatus(405);
    }

    public function test_switch_rejects_open_redirect_and_bad_locale(): void
    {
        $this->post(route('locale.switch'), ['locale' => 'en', 'redirect' => '//evil.example'])
            ->assertRedirect('/');
        $this->post(route('locale.switch'), ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_user_preference_applies_on_new_session(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['locale' => 'fr'])->save();

        $this->actingAs($user)->get('/privacy')->assertSee('<html lang="fr"', false);
    }

    public function test_french_translations_load(): void
    {
        app()->setLocale('fr');
        $this->assertSame('Adhésion', __('common.nav.membership'));
        $this->assertSame('En cours d’examen', __('common.status.under_review'));
        $this->assertStringContainsString('obligatoire', __('validation.required', ['attribute' => 'nom']));
    }

    public function test_common_keys_match_between_locales(): void
    {
        $fr = array_keys(Arr::dot(require lang_path('fr/common.php')));
        $en = array_keys(Arr::dot(require lang_path('en/common.php')));
        sort($fr);
        sort($en);
        $this->assertSame($en, $fr);
    }

    public function test_formatting_helpers(): void
    {
        $this->assertSame('2 547', Format::number(2547, locale: 'fr'));
        $this->assertSame('2,547', Format::number(2547, locale: 'en'));
        $this->assertSame('10 000 FCFA', Format::money(10000));
        $this->assertSame('06 Oct 2026', Format::date('2026-10-06', 'en'));
        $this->assertSame('06 oct. 2026', Format::date('2026-10-06', 'fr'));
    }

    public function test_switcher_component_renders(): void
    {
        $html = (string) $this->blade('<x-fx.locale-switch />');
        $this->assertStringContainsString('name="locale" value="fr"', $html);
        $this->assertStringContainsString('name="locale" value="en"', $html);
        $this->assertStringContainsString('_token', $html);
    }
}
