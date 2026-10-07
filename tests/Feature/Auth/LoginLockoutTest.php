<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An account is locked after repeated failures even when the attacker
 * rotates IP addresses.
 */
final class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_logins_from_many_ips_lock_the_account(): void
    {
        $user = User::factory()->create(['email' => 'target@example.com', 'password' => 'correct-horse-battery']);

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->post('/login', ['email' => 'target@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', ['email' => 'target@example.com', 'password' => 'correct-horse-battery'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Please try again in 15 minute(s).']);

        $this->assertGuest();
        $this->assertNotNull($user->fresh());
    }

    public function test_a_successful_login_resets_the_account_counter(): void
    {
        User::factory()->create(['email' => 'target@example.com', 'password' => 'correct-horse-battery']);

        for ($i = 1; $i <= 4; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->post('/login', ['email' => 'target@example.com', 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/login', ['email' => 'target@example.com', 'password' => 'correct-horse-battery'])
            ->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }
}
