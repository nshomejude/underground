<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Application\ApiProduct\IssuedSecret;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Shared\Api\ApiKeys;
use Shared\Api\ScopePolicy;
use Shared\Exceptions\DomainRuleViolation;

final class CreateApiKeyHandler
{
    public function __construct(private readonly ScopePolicy $scopes, private readonly ApiKeys $keys) {}

    public function __invoke(CreateApiKey $command): IssuedSecret
    {
        $user = User::query()->findOrFail($command->userId);

        $scopes = array_values(array_unique($command->scopes));
        if ($scopes === []) {
            throw ApiProductException::invalid('scopes', 'Choose at least one scope.');
        }
        $allowed = $this->scopes->allowedFor($user);
        foreach ($scopes as $scope) {
            if (! in_array($scope, $allowed, true)) {
                throw ApiProductException::invalid('scopes', "The scope [{$scope}] is not available to you.");
            }
        }

        $limit = (int) config('api.max_keys_per_member', 10);
        if ($user->tokens()->count() >= $limit) {
            throw ApiProductException::invalid('name', "You can hold up to {$limit} keys. Revoke one before creating another.");
        }

        try {
            $token = $this->keys->issue($user, $command->name, $scopes, $command->expiresAt);
        } catch (DomainRuleViolation $e) {
            throw ApiProductException::invalid('scopes', $e->getMessage());
        }

        return new IssuedSecret((int) $token->accessToken->getKey(), $token->plainTextToken);
    }
}
