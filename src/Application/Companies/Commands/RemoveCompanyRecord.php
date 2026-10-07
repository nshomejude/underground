<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** Deletes a catalogue offering, key person or branch of a company. */
final readonly class RemoveCompanyRecord
{
    public function __construct(
        public string $kind,
        public int $companyId,
        public int $actorId,
        public int $recordId,
    ) {}
}
