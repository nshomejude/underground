<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;
use Application\Companies\Commands\ChangeCompanyStatus;

final class CompanyDirectoryPagesTest extends CompaniesTestCase
{
    private function listedMember(string $name): User
    {
        $user = $this->voter($name);
        $user->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        MemberProfile::factory()->complete()->create(['user_id' => $user->id, 'display_name' => $name]);

        return $user;
    }

    public function test_members_browse_filter_and_open_listed_companies(): void
    {
        $viewer = $this->listedMember('Viewer');
        $this->companyFor($this->voter('Owner'));
        $hidden = $this->companyFor($this->voter('Other'), ['legal_name' => 'Hidden SA', 'region' => 'centre']);
        $this->bus()->dispatch(new ChangeCompanyStatus($hidden->id, $this->admin()->id, 'suspended'));

        $this->actingAs($viewer)->get(route('companies.index'))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertDontSee('Hidden SA');
        $this->actingAs($viewer)->get(route('companies.index', ['region' => 'centre']))->assertOk()
            ->assertDontSee('Acme Cameroun SARL')->assertSee('No companies found');
        $this->actingAs($viewer)->get(route('companies.index', ['region' => 'atlantis']))->assertSessionHasErrors('region');

        $this->actingAs($viewer)->get(route('companies.show', 'acme-cameroun-sarl'))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertSee('Littoral');
        $this->actingAs($viewer)->get(route('companies.show', $hidden->slug))->assertNotFound();
    }

    public function test_the_registry_needs_an_approved_member(): void
    {
        $this->get(route('companies.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('companies.index'))->assertRedirect(route('account.show'));
    }
}
