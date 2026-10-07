<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** A signer of a successful petition gets (idempotently) their participation certificate. Returns its id. */
final readonly class IssueSignatoryCertificate
{
    public function __construct(public int $petitionId, public int $userId) {}
}
