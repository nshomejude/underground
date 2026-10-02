<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

/** Issue an API key with scopes capped by the member's tier. Handler returns IssuedSecret. */
final readonly class CreateApiKey
{
    /** @param  list<string>  $scopes */
    public function __construct(public int $userId, public string $name, public array $scopes, public ?\DateTimeInterface $expiresAt = null) {}
}
