<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/**
 * Adds a file to the company's private document vault, pending staff review.
 * Carries the uploaded file's local path (not the UploadedFile) so the command stays serialisable.
 */
final readonly class UploadCompanyDocument
{
    public function __construct(
        public int $companyId,
        public int $actorId,
        public string $type,
        public string $localPath,
        public string $originalName,
        public ?string $issuedAt = null,
        public ?string $expiresAt = null,
    ) {}
}
