<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Commands;

/**
 * Adds a new version of the split rule for a payment purpose, in force from
 * $effectiveFrom (today or later: rule changes never rewrite history).
 * $shares: beneficiary code => percent ("72", "72.5"); the residual beneficiary
 * (FECAPME) gets the rest. Returns the rule id.
 */
final readonly class SetSplitRule
{
    /** @param array<string, string|int|float> $shares */
    public function __construct(
        public int $actorId,
        public string $purpose,
        public string $effectiveFrom,
        public array $shares,
        public string $reason,
    ) {}
}
