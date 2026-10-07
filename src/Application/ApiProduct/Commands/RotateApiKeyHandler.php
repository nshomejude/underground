<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Application\ApiProduct\IssuedSecret;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Illuminate\Support\Facades\DB;
use Shared\Api\ApiKeys;
use Shared\Api\ScopePolicy;

final class RotateApiKeyHandler
{
    public function __construct(private readonly ScopePolicy $scopes, private readonly ApiKeys $keys) {}

    public function __invoke(RotateApiKey $command): IssuedSecret
    {
        $user = User::query()->findOrFail($command->userId);
        $old = $user->tokens()->whereKey($command->tokenId)->first() ?? throw ApiProductException::notFound('API key');

        // The new key keeps only what the member's tier still allows.
        $abilities = array_values(array_intersect((array) $old->abilities, $this->scopes->allowedFor($user)));
        if ($abilities === []) {
            throw ApiProductException::invalid('scopes', 'None of this key\'s scopes are available to you any more. Create a new key instead.');
        }

        return DB::transaction(function () use ($user, $old, $abilities): IssuedSecret {
            $new = $this->keys->issue($user, $old->name, $abilities); // fresh default TTL
            $old->delete();

            return new IssuedSecret((int) $new->accessToken->getKey(), $new->plainTextToken);
        });
    }
}
