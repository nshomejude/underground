<?php

declare(strict_types=1);

namespace Domain\Projects;

use InvalidArgumentException;

/** Derived funding figures. Raised comes from confirmed contributions; spent from recorded expenses. Integer minor units only. */
final readonly class FundingProgress
{
    public function __construct(
        public ?int $goalMinor,
        public int $raisedMinor,
        public int $spentMinor = 0,
        public string $currency = 'XAF',
    ) {
        if ($raisedMinor < 0 || $spentMinor < 0 || ($goalMinor !== null && $goalMinor < 0)) {
            throw new InvalidArgumentException('Funding amounts cannot be negative.');
        }
    }

    public function remainingMinor(): int
    {
        return $this->goalMinor === null ? 0 : max(0, $this->goalMinor - $this->raisedMinor);
    }

    /** Whole percent, capped at 100 (0 when no goal is set). */
    public function percent(): int
    {
        if ($this->goalMinor === null || $this->goalMinor === 0) {
            return 0;
        }

        return (int) min(100, intdiv($this->raisedMinor * 100, $this->goalMinor));
    }

    public function goalReached(): bool
    {
        return $this->goalMinor !== null && $this->goalMinor > 0 && $this->raisedMinor >= $this->goalMinor;
    }

    public function balanceMinor(): int
    {
        return $this->raisedMinor - $this->spentMinor;
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'goal_minor' => $this->goalMinor,
            'raised_minor' => $this->raisedMinor,
            'remaining_minor' => $this->remainingMinor(),
            'spent_minor' => $this->spentMinor,
            'balance_minor' => $this->balanceMinor(),
            'percent_funded' => $this->percent(),
            'currency' => $this->currency,
        ];
    }
}
