<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class HorizonAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_horizon_lives_under_admin(): void
    {
        $this->assertSame('admin/horizon', config('horizon.path'));
    }

    public function test_only_admins_with_two_factor_may_view_horizon(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $adminWithout2fa = User::factory()->create(['is_admin' => true]);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        $this->assertFalse(Gate::forUser($member)->check('viewHorizon'));
        $this->assertFalse(Gate::forUser($adminWithout2fa)->check('viewHorizon'));
        $this->assertTrue(Gate::forUser($admin->fresh())->check('viewHorizon'));
    }

    public function test_the_dashboard_is_forbidden_to_guests_and_non_admins(): void
    {
        $this->get('/admin/horizon')->assertForbidden();

        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->get('/admin/horizon')->assertForbidden();
    }
}
