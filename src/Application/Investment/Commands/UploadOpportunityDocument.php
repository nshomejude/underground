<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Add a private data-room document to a round. Returns the document id. */
final readonly class UploadOpportunityDocument
{
    public function __construct(
        public int $opportunityId,
        public int $actorId,
        public string $kind,
        public string $localPath,
        public string $originalName,
        // Open to the company's staff role too (owner/admin and granted investors always can).
        public bool $staffVisible = false,
    ) {}
}
