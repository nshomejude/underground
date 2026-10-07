<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** An admin withdraws an issued petition certificate; /verify then shows it as revoked. */
final readonly class RevokePetitionCertificate
{
    public function __construct(public int $certificateId, public int $adminId, public string $reason) {}
}
