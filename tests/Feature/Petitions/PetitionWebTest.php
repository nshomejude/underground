<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\Models\PetitionModel;

final class PetitionWebTest extends PetitionsTestCase
{
    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('petitions.index'))->assertRedirect(route('login'));
    }

    public function test_a_member_creates_a_petition_through_the_form(): void
    {
        $author = $this->voter('Author Person');

        $this->actingAs($author)->get(route('petitions.create'))->assertOk()->assertSee('Start a petition');

        $response = $this->actingAs($author)->post(route('petitions.store'), $this->payload(['closes_at' => now()->addDays(5)->format('Y-m-d\TH:i')]));

        $petition = PetitionModel::query()->firstOrFail();
        $response->assertRedirect(route('petitions.show', $petition->slug));
        $this->actingAs($author)->get(route('petitions.show', $petition->slug))->assertOk()->assertSee('Awaiting moderation');
    }

    public function test_invalid_input_is_reported_beside_the_field(): void
    {
        $this->actingAs($this->voter())->post(route('petitions.store'), $this->payload(['closes_at' => now()->addHour()->toIso8601String()]))
            ->assertSessionHasErrors('closes_at');
    }

    public function test_drafts_are_hidden_from_other_members(): void
    {
        $petition = $this->draft();

        $this->actingAs($this->voter('Other'))->get(route('petitions.show', $petition->slug))->assertNotFound();
        $this->actingAs($this->voter('Other 2'))->get(route('petitions.index'))->assertOk()->assertDontSee($petition->title);
    }

    public function test_members_sign_and_withdraw_from_the_page(): void
    {
        $petition = $this->openPetition();
        $signer = $this->voter('Signer');

        $this->actingAs($signer)->get(route('petitions.show', $petition->slug))->assertOk()->assertSee('Sign this petition');
        $this->actingAs($signer)->post(route('petitions.sign', $petition->slug), ['signer_role' => 'CEO'])
            ->assertRedirect(route('petitions.show', $petition->slug));
        $this->assertSame(1, $petition->refresh()->signatures_count);

        $this->actingAs($signer)->from(route('petitions.show', $petition->slug))
            ->post(route('petitions.sign', $petition->slug))->assertSessionHasErrors('petition');

        $this->actingAs($signer)->delete(route('petitions.unsign', $petition->slug))->assertRedirect();
        $this->assertSame(0, $petition->refresh()->signatures_count);
    }

    public function test_certificates_download_for_signers_only(): void
    {
        $ada = $this->voter('Ada Obi');
        $petition = $this->closedPetition([$ada, $this->voter('Ben Eze')]);

        $response = $this->actingAs($ada)->get(route('petitions.certificate', $petition->slug));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertSame(PetitionCertificateModel::query()->firstOrFail()->pdf_sha256, $response->headers->get('X-Content-SHA256'));

        // Issuing is a state change: a GET never issues (no cross-site trigger), only the POST form does.
        $issued = fn (): int => PetitionCertificateModel::query()->whereNotNull('signature_id')->count();
        $this->actingAs($ada)->get(route('petitions.participation', $petition->slug))->assertNotFound();
        $this->assertSame(0, $issued());
        $this->assertSame(['POST'], Route::getRoutes()->getByName('petitions.participation.issue')->methods());
        $this->assertContains('web', Route::getRoutes()->getByName('petitions.participation.issue')->gatherMiddleware());
        $this->actingAs($ada)->post(route('petitions.participation.issue', $petition->slug))
            ->assertRedirect(route('petitions.participation', $petition->slug));
        $this->assertSame(1, $issued());
        $this->actingAs($ada)->get(route('petitions.participation', $petition->slug))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->voter('Stranger'))->get(route('petitions.certificate', $petition->slug))->assertNotFound();
    }

    public function test_admin_moderates_closes_and_delivers(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $petition = $this->draft();

        $this->actingAs($admin)->get(route('admin.petitions.index'))->assertOk()->assertSee($petition->title);
        $this->actingAs($admin)->get(route('admin.petitions.show', $petition->id))->assertOk()->assertSee('Approve and open');

        $this->actingAs($admin)->post(route('admin.petitions.moderate', $petition->id), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('open', $petition->refresh()->status);

        $this->actingAs($admin)->post(route('admin.petitions.deliver', $petition->id), ['note' => 'x'])->assertSessionHasErrors('petition');

        foreach (['A One', 'B Two'] as $name) {
            $this->actingAs($this->voter($name))->post(route('petitions.sign', $petition->slug));
        }

        $this->actingAs($admin)->post(route('admin.petitions.close', $petition->id))->assertRedirect();
        $this->assertSame('succeeded', $petition->refresh()->outcome);

        $this->actingAs($admin)->post(route('admin.petitions.deliver', $petition->id), ['note' => 'Handed to the Minister'])->assertRedirect();
        $this->assertSame('delivered', $petition->refresh()->status);

        $this->actingAs($admin)->get(route('admin.petitions.certificate', $petition->id))->assertOk();
        $certificate = PetitionCertificateModel::query()->firstOrFail();
        $this->actingAs($admin)->post(route('admin.petitions.certificates.revoke', $certificate->id), ['reason' => 'Error'])->assertRedirect();
        $this->assertNotNull($certificate->refresh()->revoked_at);
    }

    public function test_non_admins_cannot_reach_the_admin_pages(): void
    {
        $petition = $this->draft();

        $this->actingAs($this->voter('Member'))->get(route('admin.petitions.index'))->assertForbidden();
        $this->actingAs($this->voter('Member 2'))->post(route('admin.petitions.moderate', $petition->id), ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('draft', $petition->refresh()->status);
    }
}
