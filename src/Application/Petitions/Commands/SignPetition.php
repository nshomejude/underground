<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** A member in good standing signs an open petition, once. Returns the signature id. */
final readonly class SignPetition
{
    public function __construct(
        public int $petitionId,
        public int $userId,
        public ?string $signerRole = null,
        public ?string $comment = null,
        public ?string $ip = null,
    ) {}
}
