<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/**
 * Creates (recordId null) or replaces a catalogue offering, key person or branch of a company.
 * kind is one of CompanyRecords::OFFERING | PERSON | BRANCH. Returns the record id.
 */
final readonly class SaveCompanyRecord
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public string $kind,
        public int $companyId,
        public int $actorId,
        public array $data,
        public ?int $recordId = null,
    ) {}
}
