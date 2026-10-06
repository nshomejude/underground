<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Motion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdminMotionCancelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $motion = Motion::factory()->create();

        $this->post(route('admin.motions.cancel', $motion), ['reason' => 'Withdrawn'])->assertRedirect(route('login'));
        $this->assertSame(Motion::OPEN, $motion->fresh()->status);
    }

    public function test_non_admins_are_forbidden(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $motion = Motion::factory()->create(['created_by' => $member->id]);

        $this->actingAs($member)->post(route('admin.motions.cancel', $motion), ['reason' => 'Withdrawn'])->assertForbidden();
        $this->assertSame(Motion::OPEN, $motion->fresh()->status);
    }

    public function test_admin_can_cancel_an_open_motion(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $motion = Motion::factory()->create();

        $this->actingAs($admin)->post(route('admin.motions.cancel', $motion), ['reason' => 'Superseded by a new motion'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.motions.show', $motion));

        $motion->refresh();
        $this->assertSame(Motion::CANCELLED, $motion->status);
        $this->assertSame('Superseded by a new motion', $motion->cancel_reason);
        $this->assertNotNull($motion->cancelled_at);
    }

    public function test_reason_is_required(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $motion = Motion::factory()->create();

        $this->actingAs($admin)->post(route('admin.motions.cancel', $motion), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.motions.cancel', $motion), [])->assertSessionHasErrors('reason');
        $this->assertSame(Motion::OPEN, $motion->fresh()->status);
    }

    public function test_a_closed_motion_cannot_be_cancelled(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $motion = Motion::factory()->create(['status' => Motion::PASSED]);

        $this->actingAs($admin)->post(route('admin.motions.cancel', $motion), ['reason' => 'Too late'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(Motion::PASSED, $motion->fresh()->status);
    }
}
