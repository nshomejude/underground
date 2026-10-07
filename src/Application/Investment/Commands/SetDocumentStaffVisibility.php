<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** The company owner/admin opens (or closes) one data-room document to the company's staff role. */
final readonly class SetDocumentStaffVisibility
{
    public function __construct(
        public int $documentId,
        public int $actorId,
        public bool $staffVisible,
    ) {}
}
