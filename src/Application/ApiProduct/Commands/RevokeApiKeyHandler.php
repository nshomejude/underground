<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Domain\ApiProduct\Exceptions\ApiProductException;

final class RevokeApiKeyHandler
{
    public function __invoke(RevokeApiKey $command): void
    {
        $user = User::query()->findOrFail($command->userId);
        $token = $user->tokens()->whereKey($command->tokenId)->first() ?? throw ApiProductException::notFound('API key');
        $token->delete();
    }
}
