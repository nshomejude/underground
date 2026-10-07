<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdminVerificationNotesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();

        $this->post(route('admin.verifications.notes', ['identity', $row->id]), ['notes' => 'x'])
            ->assertRedirect(route('login'));
    }

    public function test_non_admins_are_forbidden(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->post(route('admin.verifications.notes', ['identity', $row->id]), ['notes' => 'Sneaky'])
            ->assertForbidden();

        $this->assertNull($row->fresh()->reviewer_notes);
    }

    public function test_admin_can_save_notes_on_an_identity_submission(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->from(route('admin.verifications.show', ['identity', $row->id]))
            ->post(route('admin.verifications.notes', ['identity', $row->id]), ['notes' => 'Passport checked against registry.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.verifications.show', ['identity', $row->id]));

        $this->assertSame('Passport checked against registry.', $row->fresh()->reviewer_notes);
        $this->assertDatabaseHas('verification_events', [
            'kind' => 'identity', 'verification_id' => $row->id, 'event' => 'note_saved', 'actor_id' => $admin->id,
        ]);
    }

    public function test_admin_can_save_notes_on_a_company_submission(): void
    {
        $row = CompanyVerification::factory()->create(['status' => 'submitted', 'submitted_at' => now()]);

        $this->actingAs($this->admin())
            ->post(route('admin.verifications.notes', ['company', $row->id]), ['notes' => 'Registry extract on file.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('Registry extract on file.', $row->fresh()->reviewer_notes);
    }

    public function test_an_admin_cannot_annotate_their_own_submission(): void
    {
        $admin = $this->admin();
        $row = IdentityVerification::factory()->submitted()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)->post(route('admin.verifications.notes', ['identity', $row->id]), ['notes' => 'Self'])
            ->assertForbidden();

        $this->assertNull($row->fresh()->reviewer_notes);
    }

    public function test_notes_are_validated(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();

        $this->actingAs($this->admin())
            ->post(route('admin.verifications.notes', ['identity', $row->id]), ['notes' => str_repeat('a', 3001)])
            ->assertSessionHasErrors('notes');

        $this->assertNull($row->fresh()->reviewer_notes);
    }

    public function test_unknown_kind_or_id_is_not_found(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.verifications.notes', ['passport', 1]), ['notes' => 'x'])->assertNotFound();
        $this->actingAs($admin)->post(route('admin.verifications.notes', ['identity', 999]), ['notes' => 'x'])->assertNotFound();
    }
}
