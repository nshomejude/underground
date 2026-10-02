<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

/** Replace a key with a new secret (same name and scopes); the old secret stops working. Handler returns IssuedSecret. */
final readonly class RotateApiKey
{
    public function __construct(public int $userId, public int $tokenId) {}
}
