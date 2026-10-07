<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** A signer withdraws their own signature while the petition is still open. */
final readonly class RevokeSignature
{
    public function __construct(public int $petitionId, public int $userId) {}
}
