<?php

declare(strict_types=1);

namespace Domain\Accounting\Entries;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * A journal entry about to be posted. The invariant (at least two lines, sum of
 * debits = sum of credits, one currency) is enforced here; PostgreSQL enforces
 * the balance again with a deferred constraint trigger.
 */
final readonly class EntryDraft
{
    /** @param list<EntryLine> $lines */
    public function __construct(
        public string $journal,
        public DateTimeImmutable $date,
        public string $description,
        public array $lines,
        public string $currency,
        public string $sourceType,
        public string $sourceId,
        public ?string $reference = null,
    ) {
        if (count($lines) < 2) {
            throw RuleViolation::invalid('An entry needs at least two lines.', 'lines');
        }
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw RuleViolation::invalid('The currency must be a 3-letter ISO code.', 'currency');
        }
        if ($this->totalDebit() !== $this->totalCredit()) {
            throw RuleViolation::invalid(sprintf(
                'The entry does not balance: debits %d, credits %d.', $this->totalDebit(), $this->totalCredit(),
            ), 'lines');
        }
        if (trim($description) === '') {
            throw RuleViolation::invalid('A description is required.', 'description');
        }
    }

    public function totalDebit(): int
    {
        return array_sum(array_map(static fn (EntryLine $l): int => $l->debitMinor, $this->lines));
    }

    public function totalCredit(): int
    {
        return array_sum(array_map(static fn (EntryLine $l): int => $l->creditMinor, $this->lines));
    }
}
