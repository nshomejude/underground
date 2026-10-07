<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/**
 * Create or change the actor's company report for a fiscal year. A draft is edited in place; changing a
 * submitted/acknowledged/queried report archives the previous figures as a revision and returns it to draft.
 * Returns the report id.
 */
final readonly class SaveFinancialReport
{
    /** @param array<string, mixed> $figures validated FinancialInput fields */
    public function __construct(
        public int $actorId,
        public int $fiscalYear,
        public array $figures,
        public ?string $attachmentPath = null,
        public ?string $attachmentName = null,
    ) {}
}
