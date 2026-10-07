<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/**
 * A finance admin posts a manual entry. Lines use account CODES of the active chart:
 * list<array{account_code: string, debit_minor?: int, credit_minor?: int, project_id?: int|null, member_id?: int|null, memo?: string|null}>.
 * Returns the entry id.
 */
final readonly class PostManualEntry
{
    /** @param list<array<string, mixed>> $lines */
    public function __construct(
        public int $actorId,
        public string $journal,
        public string $date,
        public string $description,
        public array $lines,
        public string $currency = 'XAF',
        public ?string $reference = null,
    ) {}
}
