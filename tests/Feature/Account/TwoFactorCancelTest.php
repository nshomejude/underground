<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TwoFactorCancelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->post(route('account.two-factor.cancel'))->assertRedirect(route('login'));
    }

    public function test_cancel_discards_a_pending_enrolment(): void
    {
        $user = User::factory()->create();
        TwoFactor::beginEnrolment($user);
        $this->assertTrue($user->fresh()->hasPendingTwoFactorSetup());

        $this->actingAs($user)->post(route('account.two-factor.cancel'))
            ->assertRedirect(route('account.security'));

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertFalse($user->fresh()->hasPendingTwoFactorSetup());
    }

    public function test_cancel_does_not_disable_confirmed_two_factor(): void
    {
        $user = User::factory()->create();
        TwoFactor::beginEnrolment($user);
        TwoFactor::confirm($user->fresh());
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($user->fresh())->post(route('account.two-factor.cancel'))
            ->assertRedirect(route('account.security'));

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_cancel_only_affects_the_signed_in_user(): void
    {
        $other = User::factory()->create();
        TwoFactor::beginEnrolment($other);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('account.two-factor.cancel'))->assertRedirect(route('account.security'));

        $this->assertTrue($other->fresh()->hasPendingTwoFactorSetup());
    }
}
