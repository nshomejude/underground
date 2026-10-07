<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** A staff admin accepts or rejects a pending company document. */
final readonly class ReviewCompanyDocument
{
    public function __construct(
        public int $documentId,
        public int $actorId,
        public bool $accept,
        public ?string $note = null,
    ) {}
}
