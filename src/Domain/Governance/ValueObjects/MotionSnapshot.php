<?php

declare(strict_types=1);

namespace Domain\Governance\ValueObjects;

use Carbon\CarbonInterface;

/** The state of a motion that the voting rules read. Immutable; loaded by a repository. */
final readonly class MotionSnapshot
{
    /** @param list<string> $choices */
    public function __construct(
        public int $id,
        public int $createdBy,
        public string $title,
        public string $status,
        public string $kind,
        public int $minTierRank,
        public array $choices,
        public int $quorum,
        public float $passThreshold,
        public bool $anonymous,
        public bool $allowChange,
        public bool $weighted,
        public string $showResults,
        public ?CarbonInterface $opensAt,
        public ?CarbonInterface $closesAt,
        public ?CarbonInterface $publishedAt,
        public bool $hasVotes,
        public ?string $outcome = null,
        public ?CarbonInterface $closedAt = null,
        public bool $closedEarly = false,
    ) {}

    public function isDraft(): bool
    {
        return $this->status === MotionStatus::DRAFT;
    }

    public function isCancelled(): bool
    {
        return $this->status === MotionStatus::CANCELLED;
    }

    public function isDecision(): bool
    {
        return $this->kind === 'decision';
    }

    public function isDecided(): bool
    {
        return in_array($this->status, MotionStatus::DECIDED, true);
    }

    /** Published and waiting for opens_at. */
    public function isScheduled(CarbonInterface $now): bool
    {
        return $this->status === MotionStatus::OPEN && $this->opensAt !== null && $this->opensAt->gt($now);
    }

    /** Accepting votes right now. */
    public function isOpenNow(CarbonInterface $now): bool
    {
        return $this->status === MotionStatus::OPEN
            && ($this->opensAt === null || $this->opensAt->lte($now))
            && $this->closesAt !== null && $this->closesAt->gt($now);
    }

    public function isDue(CarbonInterface $now): bool
    {
        return $this->status === MotionStatus::OPEN && $this->closesAt !== null && $this->closesAt->lte($now);
    }
}
