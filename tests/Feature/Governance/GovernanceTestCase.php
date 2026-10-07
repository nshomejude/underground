<?php

declare(strict_types=1);

namespace Tests\Feature\Governance;

use App\Models\IdentityVerification;
use App\Models\Motion;
use App\Models\User;
use Tests\Feature\Messaging\MessagingTestCase;
use Tests\Support\ActsAsApiKey;
use Tests\Support\CapturesOutboxEvents;

abstract class GovernanceTestCase extends MessagingTestCase
{
    use ActsAsApiKey;
    use CapturesOutboxEvents;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureOutbox();
    }

    /** An approved member with a verified email, optionally identity verified. */
    protected function voter(string $name = 'Voter', string $tier = 'institutional-partner', bool $identity = true): User
    {
        $user = $this->member($name, $tier);
        $user->forceFill(['email_verified_at' => now()])->save();

        if ($identity) {
            IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        }

        return $user;
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** @param array<string, mixed> $over */
    protected function openMotion(array $over = []): Motion
    {
        return Motion::factory()->create($over);
    }

    /** @return array<string, mixed> */
    protected function motionPayload(array $over = []): array
    {
        return $over + [
            'title' => 'Adopt the new charter', 'summary' => 'Short', 'body' => 'Long text',
            'kind' => 'decision', 'min_tier_rank' => 2, 'quorum' => 3, 'pass_threshold' => 60,
            'show_results' => 'after_close', 'closes_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ];
    }
}
