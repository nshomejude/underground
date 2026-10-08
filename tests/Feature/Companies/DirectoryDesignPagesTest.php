<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;

final class DirectoryDesignPagesTest extends CompaniesTestCase
{
    private function listedMember(string $name): User
    {
        $user = $this->voter($name);
        $user->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        MemberProfile::factory()->complete()->create(['user_id' => $user->id, 'display_name' => $name]);

        return $user;
    }

    public function test_search_hides_companies_from_guests_and_shows_them_to_members(): void
    {
        $this->companyFor($this->voter('Owner'));

        $this->get(route('search', ['q' => 'Acme']))->assertOk()
            ->assertDontSee('Acme Cameroun SARL')->assertSee('visible to approved members');

        $this->actingAs($this->listedMember('Viewer'))->get(route('search', ['q' => 'Acme']))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertSee(route('companies.show', 'acme-cameroun-sarl'), false);

        $this->get(route('search', ['q' => 'a']))->assertOk()->assertSee('at least two characters');
    }

    public function test_verify_input_page_redirects_a_typed_code_to_the_result(): void
    {
        $this->get(route('verify.index'))->assertOk()->assertSee('Verify a membership');
        $this->get(route('verify.index', ['token' => 'ABC123']))->assertRedirect(route('verify.show', 'ABC123'));
        $this->from(route('verify.index'))->get(route('verify.index', ['token' => 'bad token!']))
            ->assertSessionHasErrors('token');
    }

    public function test_directory_pages_render_in_french(): void
    {
        $this->companyFor($this->voter('Owner'));
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');

        $this->actingAs($this->listedMember('Viewer'))->get(route('companies.index'))->assertOk()
            ->assertSee('Découvrez nos entreprises membres')->assertSee('Membre vérifié');
        $this->get(route('verify.index'))->assertSee('Vérifier une adhésion');
        $this->get(route('services.digital'))->assertOk()->assertSee('Services numériques')->assertSee('Annuaire des membres');
    }
}
