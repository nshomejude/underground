<?php

declare(strict_types=1);

namespace Domain\Dues;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/** What a tier owes for a year, when it is due, and how many days of grace follow. */
final readonly class DuesSchedule
{
    public function __construct(
        public ?int $id,
        public string $tierSlug,
        public int $year,
        public int $amountMinor,
        public string $currency,
        public DateTimeImmutable $dueDate,
        public int $graceDays,
    ) {
        if ($amountMinor <= 0) {
            throw RuleViolation::invalid('The dues amount must be positive.', 'amount_minor');
        }
        if ($year < 2000 || $year > 2100) {
            throw RuleViolation::invalid('Choose a year between 2000 and 2100.', 'year');
        }
        if ($graceDays < 0 || $graceDays > 365) {
            throw RuleViolation::invalid('Grace must be between 0 and 365 days.', 'grace_days');
        }
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw RuleViolation::invalid('Use a 3-letter currency code.', 'currency');
        }
    }

    public function graceUntil(): DateTimeImmutable
    {
        return $this->dueDate->modify('+'.$this->graceDays.' days');
    }
}
