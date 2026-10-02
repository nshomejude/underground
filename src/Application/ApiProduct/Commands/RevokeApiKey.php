<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

final readonly class RevokeApiKey
{
    public function __construct(public int $userId, public int $tokenId) {}
}
