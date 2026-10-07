<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;
use Application\Companies\Commands\ChangeCompanyStatus;

final class DirectoryCompanyCardsTest extends CompaniesTestCase
{
    private function listedMember(string $name, array $profile = []): User
    {
        $user = $this->voter($name);
        $user->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        MemberProfile::factory()->complete()->create($profile + ['user_id' => $user->id, 'display_name' => $name]);

        return $user;
    }

    public function test_directory_and_matches_show_the_listed_company_of_each_member(): void
    {
        $viewer = $this->listedMember('Viewer Vee');
        $owner = $this->listedMember('Owner Olu', ['organisation_name' => 'Old Org Name']);
        $this->companyFor($owner, ['legal_name' => 'Acme Cameroun SARL']);

        $this->actingAs($viewer)->get(route('network.index'))
            ->assertOk()
            ->assertSee('data-company="acme-cameroun-sarl"', false)
            ->assertSee('Acme Cameroun SARL')
            ->assertSee('Littoral')
            ->assertDontSee('Old Org Name');
    }

    public function test_members_without_a_listed_company_keep_their_organisation_name(): void
    {
        $viewer = $this->listedMember('Viewer Vee');
        $owner = $this->listedMember('Owner Olu', ['organisation_name' => 'Fallback Org']);
        $company = $this->companyFor($owner, ['legal_name' => 'Suspended SA']);
        $this->bus()->dispatch(new ChangeCompanyStatus($company->id, $this->admin()->id, 'suspended'));

        $this->actingAs($viewer)->get(route('network.index'))
            ->assertOk()
            ->assertSee('Fallback Org')
            ->assertDontSee('Suspended SA');
    }
}
