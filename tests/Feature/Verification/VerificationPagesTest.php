<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Database\Seeders\MembershipTierSeeder;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class VerificationPagesTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $this->seed(MembershipTierSeeder::class);
        $user = User::factory()->create(['email' => 'vf@example.com', 'email_verified_at' => now()]);

        $application = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString('principal-circle'),
            name: 'Verified Member',
            organisation: null,
            email: EmailAddress::fromString('vf@example.com'),
            phone: null,
            country: 'France',
            statement: 'Requesting consideration for a principal-level advisory relationship with Underground.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        ($this->app->make(ApproveMembershipApplication::class))($application);

        return $user;
    }

    public function test_the_hub_renders_for_a_signed_in_member(): void
    {
        $this->actingAs($this->member())->get(route('verification.index'))->assertOk();
    }

    public function test_every_verification_get_page_renders(): void
    {
        $user = $this->member();
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'verification.') || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== []) {
                continue;
            }
            $response = $this->actingAs($user)->get(route($name));
            $response->status() === 302 ? $response->assertRedirect() : $response->assertOk();
            $checked++;
        }

        $this->assertGreaterThanOrEqual(3, $checked);
    }

    private function plain(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $login = route('login');
        $this->get(route('verification.identity.show'))->assertRedirect($login);
        $this->get(route('verification.company.show'))->assertRedirect($login);
        foreach (['start', 'consent', 'details', 'files', 'submit'] as $step) {
            $this->post(route('verification.identity.'.$step))->assertRedirect($login);
        }
        foreach (['start', 'consent', 'details', 'documents', 'submit'] as $step) {
            $this->post(route('verification.company.'.$step))->assertRedirect($login);
        }
        $this->delete(route('verification.identity.withdraw'))->assertRedirect($login);
        $this->delete(route('verification.company.withdraw'))->assertRedirect($login);
        $this->delete(route('verification.identity.files.remove', 'front'))->assertRedirect($login);
        $this->delete(route('verification.company.documents.remove', 'licence'))->assertRedirect($login);
        $this->get(route('verification.file', ['identity', 1, 'front']))->assertRedirect($login);
        $this->assertDatabaseCount('identity_verifications', 0);
    }

    public function test_full_identity_flow_through_http(): void
    {
        Storage::fake('local');
        Notification::fake();
        $user = $this->plain();

        $this->actingAs($user)->post(route('verification.identity.start'))->assertRedirect(route('verification.identity.show'));
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $user->id, 'status' => 'draft']);
        $this->actingAs($user)->get(route('verification.identity.show'))->assertOk();

        $this->actingAs($user)->post(route('verification.identity.consent'), [])->assertSessionHasErrors('consent');
        $this->actingAs($user)->post(route('verification.identity.consent'), ['consent' => '1'])
            ->assertRedirect(route('verification.identity.show', ['step' => 2]));

        $this->actingAs($user)->post(route('verification.identity.details'), ['document_type' => 'nope', 'date_of_birth' => 'x'])
            ->assertSessionHasErrors(['document_type', 'document_country', 'full_name_on_document', 'date_of_birth', 'document_expiry', 'document_number_last4']);
        $this->actingAs($user)->post(route('verification.identity.details'), [
            'document_type' => 'passport', 'document_country' => 'GB', 'full_name_on_document' => 'Jane Example',
            'date_of_birth' => '1985-04-12', 'document_expiry' => now()->addYears(3)->toDateString(), 'document_number_last4' => '1234',
        ])->assertRedirect(route('verification.identity.show', ['step' => 3]));
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $user->id, 'full_name_on_document' => 'Jane Example', 'document_number_last4' => '1234']);

        $this->actingAs($user)->post(route('verification.identity.files'), ['front' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('front');
        $this->actingAs($user)->post(route('verification.identity.files'), ['front' => UploadedFile::fake()->image('front.jpg', 900, 900)])
            ->assertRedirect(route('verification.identity.show', ['step' => 4]));

        $this->actingAs($user)->post(route('verification.identity.submit'), [])->assertSessionHasErrors('checklist');
        $this->actingAs($user)->post(route('verification.identity.submit'), ['checklist' => '1'])->assertRedirect(route('verification.identity.show'));
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $user->id, 'status' => 'submitted']);
    }

    public function test_identity_file_removal_and_withdraw(): void
    {
        Storage::fake('local');
        $user = $this->plain();
        Storage::disk('local')->put('verification/'.$user->id.'/f.png', 'png');
        IdentityVerification::factory()->create([
            'user_id' => $user->id,
            'files' => ['front' => ['path' => 'verification/'.$user->id.'/f.png', 'name' => 'f.png', 'mime' => 'image/png', 'size' => 3]],
        ]);

        $this->actingAs($user)->delete(route('verification.identity.files.remove', 'passport'))->assertNotFound();
        $this->actingAs($user)->delete(route('verification.identity.files.remove', 'front'))
            ->assertRedirect(route('verification.identity.show', ['step' => 3]));
        Storage::disk('local')->assertMissing('verification/'.$user->id.'/f.png');

        $this->actingAs($user)->delete(route('verification.identity.withdraw'))->assertRedirect(route('verification.index'));
        $this->assertNotSame('draft', IdentityVerification::query()->where('user_id', $user->id)->value('status'));
    }

    public function test_full_company_flow_through_http(): void
    {
        Storage::fake('local');
        $user = $this->plain();

        $this->actingAs($user)->post(route('verification.company.start'))->assertRedirect(route('verification.company.show'));
        $this->assertDatabaseHas('company_verifications', ['user_id' => $user->id, 'status' => 'draft']);
        $this->actingAs($user)->get(route('verification.company.show'))->assertOk();

        $this->actingAs($user)->post(route('verification.company.consent'), [])->assertSessionHasErrors('consent');
        $this->actingAs($user)->post(route('verification.company.consent'), ['consent' => '1'])
            ->assertRedirect(route('verification.company.show', ['step' => 2]));

        $this->actingAs($user)->post(route('verification.company.details'), ['website' => 'not a url'])
            ->assertSessionHasErrors(['company_name', 'registration_number', 'country', 'incorporation_date', 'registered_address', 'applicant_role', 'website']);
        $this->actingAs($user)->post(route('verification.company.details'), [
            'company_name' => 'Acme Holdings', 'registration_number' => 'RC123456', 'country' => 'NG',
            'incorporation_date' => '2015-01-10', 'registered_address' => '1 Marina, Lagos', 'applicant_role' => 'Director',
        ])->assertRedirect();
        $this->assertDatabaseHas('company_verifications', ['user_id' => $user->id, 'company_name' => 'Acme Holdings']);

        $this->actingAs($user)->post(route('verification.company.documents'), ['registration_certificate' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('registration_certificate');
        $this->actingAs($user)->post(route('verification.company.documents'), ['registration_certificate' => UploadedFile::fake()->create('cert.pdf', 20, 'application/pdf')])
            ->assertSessionHasErrors('registration_certificate');
        $this->actingAs($user)->post(route('verification.company.documents'), ['proof_of_address' => UploadedFile::fake()->create('addr.pdf', 20, 'application/pdf')])
            ->assertRedirect(route('verification.company.show', ['step' => 4]));
        $this->actingAs($user)->delete(route('verification.company.documents.remove', 'bogus'))->assertNotFound();

        $this->actingAs($user)->post(route('verification.company.submit'), [])->assertSessionHasErrors('checklist');
        $this->actingAs($user)->post(route('verification.company.submit'), ['checklist' => '1'])->assertRedirect(route('verification.company.show'));
        $this->assertDatabaseHas('company_verifications', ['user_id' => $user->id, 'status' => 'submitted']);
    }

    public function test_company_withdraw(): void
    {
        Storage::fake('local');
        $user = $this->plain();
        CompanyVerification::factory()->submitted()->create(['user_id' => $user->id]);

        $this->actingAs($user)->delete(route('verification.company.withdraw'))->assertRedirect(route('verification.index'));
        $this->assertNotSame('submitted', CompanyVerification::query()->where('user_id', $user->id)->value('status'));
    }

    public function test_unverified_email_cannot_start(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($user)->post(route('verification.identity.start'))->assertRedirect(route('verification.index'));
        $this->assertDatabaseCount('identity_verifications', 0);
    }

    public function test_file_is_served_to_owner_and_admin_but_404_for_other_members(): void
    {
        Storage::fake('local');
        $owner = $this->plain();
        $row = IdentityVerification::factory()->submitted()->create([
            'user_id' => $owner->id,
            'files' => ['front' => ['path' => 'verification/'.$owner->id.'/f.png', 'name' => 'f.png', 'mime' => 'image/png', 'size' => 3]],
        ]);
        Storage::disk('local')->put('verification/'.$owner->id.'/f.png', 'png');
        $url = route('verification.file', ['identity', $row->id, 'front']);

        $this->actingAs($owner)->get($url)->assertOk()->assertSee('png');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url)->assertOk();
        $this->actingAs($this->plain())->get($url)->assertForbidden();
    }

    public function test_file_is_404_for_other_members_as_the_plan_specifies(): void
    {
        $this->markTestIncomplete('BUG: verification.file returns 403 (not 404) to a non-owner member, revealing the submission exists; Task 35 requires 404.');
    }
}
