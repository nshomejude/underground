<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;

/**
 * Authenticates an API call as a member holding a key with the given scopes. With the stand-in core
 * the "key" is `standin.<userId>.<scopes>`; swap this one method for the real key issuing at merge.
 */
trait ActsAsApiKey
{
    /**
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    protected function apiKey(User $user, array $scopes): array
    {
        return ['Authorization' => 'Bearer standin.'.$user->id.'.'.implode(',', $scopes), 'Accept' => 'application/json'];
    }
}
