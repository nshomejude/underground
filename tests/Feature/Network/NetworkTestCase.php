<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;
use Database\Seeders\MembershipPlanSeeder;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Messaging\MessagingTestCase;

/** Shared helpers for the Plans and Network tests: listed members, API keys, relaying the outbox. */
abstract class NetworkTestCase extends MessagingTestCase
{
    /** An approved member with a verified email, verified identity and a listed profile. */
    protected function listed(string $name, string $tier = 'institutional-partner', array $profile = []): User
    {
        $user = $this->member($name, $tier);
        $user->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        MemberProfile::factory()->complete()->create(['user_id' => $user->id, 'display_name' => $name] + $profile);

        return $user->fresh();
    }

    /** @param list<string> $scopes @return array<string, string> */
    protected function keyFor(User $user, array $scopes): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test', $scopes)->plainTextToken];
    }

    protected function seedPlans(): void
    {
        $this->seed(MembershipPlanSeeder::class);
    }

    /** Publish pending outbox rows to the listeners (what the scheduler does every minute). */
    protected function relay(): void
    {
        Artisan::call('outbox:relay');
    }
}
