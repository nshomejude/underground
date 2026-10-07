<?php

declare(strict_types=1);

namespace Domain\Accounting\Entries;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * One side of a journal entry. `account` is a LOGICAL account key (resolved
 * through the active chart's map) unless $isCode, in which case it is a code.
 * Exactly one of debit/credit is positive; amounts are integer minor units.
 */
final readonly class EntryLine
{
    private function __construct(
        public string $account,
        public int $debitMinor,
        public int $creditMinor,
        public bool $isCode = false,
        public ?int $projectId = null,
        public ?int $memberId = null,
        public ?string $memo = null,
    ) {
        if ($debitMinor < 0 || $creditMinor < 0) {
            throw RuleViolation::invalid('A line amount cannot be negative.', 'lines');
        }
        if (($debitMinor === 0) === ($creditMinor === 0)) {
            throw RuleViolation::invalid('A line is either a debit or a credit, and not zero.', 'lines');
        }
    }

    public static function debit(string $account, int $amountMinor, ?int $projectId = null, ?int $memberId = null, ?string $memo = null, bool $isCode = false): self
    {
        return new self($account, $amountMinor, 0, $isCode, $projectId, $memberId, $memo);
    }

    public static function credit(string $account, int $amountMinor, ?int $projectId = null, ?int $memberId = null, ?string $memo = null, bool $isCode = false): self
    {
        return new self($account, 0, $amountMinor, $isCode, $projectId, $memberId, $memo);
    }

    /** The same line on the other side (used by reversals). */
    public function mirrored(): self
    {
        return new self($this->account, $this->creditMinor, $this->debitMinor, $this->isCode, $this->projectId, $this->memberId, $this->memo);
    }
}
