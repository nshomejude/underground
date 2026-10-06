<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Public lookups and credential endpoints are rate limited per IP so they
 * can't be used to enumerate references or brute-force accounts.
 */
final class ThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_track_is_throttled(): void
    {
        $this->assertEleventhGetIsThrottled('/membership/track?reference=X');
    }

    public function test_confidential_inquiry_track_is_throttled(): void
    {
        $this->assertEleventhGetIsThrottled('/confidential-inquiry/track?reference=X');
    }

    public function test_login_is_throttled(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->post('/login', ['email' => "user{$i}@example.com", 'password' => 'wrong'])
                ->assertStatus(302);
        }

        $this->post('/login', ['email' => 'user11@example.com', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_reset_password_is_throttled(): void
    {
        $payload = ['token' => 'bad', 'email' => 'a@example.com', 'password' => 'x', 'password_confirmation' => 'x'];

        for ($i = 1; $i <= 10; $i++) {
            $this->post('/reset-password', $payload)->assertStatus(302);
        }

        $this->post('/reset-password', $payload)->assertStatus(429);
    }

    public function test_two_factor_challenge_is_throttled(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(302);
        }

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(429);
    }

    private function assertEleventhGetIsThrottled(string $uri): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->assertNotSame(429, $this->get($uri)->getStatusCode());
        }

        $this->get($uri)->assertStatus(429);
    }
}
