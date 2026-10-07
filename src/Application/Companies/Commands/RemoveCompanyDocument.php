<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** Deletes a document that is not yet accepted (accepted documents stay as the record; staff admins may delete any). */
final readonly class RemoveCompanyDocument
{
    public function __construct(public int $companyId, public int $actorId, public int $documentId) {}
}
