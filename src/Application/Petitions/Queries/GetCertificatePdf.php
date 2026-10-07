<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

/**
 * The stored PDF of a petition certificate the viewer may download: the record certificate
 * (author, signers and admins) or the viewer's own participation certificate.
 * Returns array{filename: string, bytes: string, sha256: string}.
 */
final readonly class GetCertificatePdf
{
    public const RECORD = 'record';

    public const PARTICIPATION = 'participation';

    public function __construct(
        public int|string $petitionKey,
        public int $viewerId,
        public string $kind = self::RECORD,
        public bool $admin = false,
    ) {}
}
