<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;

/** Authenticates an API call as a member holding a key (Sanctum token) with the given scopes. */
trait ActsAsApiKey
{
    /**
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    protected function apiKey(User $user, array $scopes): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test', $scopes)->plainTextToken, 'Accept' => 'application/json'];
    }
}
