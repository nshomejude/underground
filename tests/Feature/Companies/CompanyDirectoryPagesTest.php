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

    public function test_guests_only_see_opted_in_companies_with_public_fields(): void
    {
        $listed = $this->companyFor($this->voter('Owner'), ['phone' => '+237 699 00 11 22']);
        $this->companyFor($this->voter('Other'), ['legal_name' => 'Private Ltd']);

        $this->get(route('companies.index'))->assertOk()
            ->assertDontSee('Acme Cameroun SARL')->assertDontSee('Private Ltd');
        $this->get(route('companies.show', $listed->slug))->assertNotFound();

        $listed->forceFill(['public_listing' => true])->save();

        $this->get(route('companies.index'))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertDontSee('Private Ltd')->assertSee('Member since');
        $this->get(route('companies.show', $listed->slug))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertDontSee('+237 699 00 11 22')->assertDontSee('Products and services');
        $this->actingAs(User::factory()->create())->get(route('companies.index'))->assertOk()->assertDontSee('Private Ltd');

        $this->actingAs($this->listedMember('Viewer'))->get(route('companies.index'))->assertOk()
            ->assertSee('Acme Cameroun SARL')->assertSee('Private Ltd');
    }

    public function test_owners_can_opt_in_to_the_public_listing(): void
    {
        $owner = $this->listedMember('Owner');
        $company = $this->companyFor($owner);

        $this->actingAs($owner)->put(route('account.company.update'), ['legal_name' => $company->legal_name, 'public_listing' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) $company->fresh()->public_listing);

        $this->actingAs($owner)->put(route('account.company.update'), ['legal_name' => $company->legal_name, 'public_listing' => '0']);
        $this->assertFalse((bool) $company->fresh()->public_listing);
    }
}
