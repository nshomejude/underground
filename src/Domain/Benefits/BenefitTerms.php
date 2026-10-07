<?php

declare(strict_types=1);

namespace Domain\Benefits;

use DateTimeImmutable;

/** The parts of a benefit that decide who may claim it and when. */
final readonly class BenefitTerms
{
    public function __construct(
        public BenefitStatus $status,
        public int $minTierRank = 1,
        public bool $requiresGoodStanding = true,
        public ?int $perMemberLimit = null,
        public ?int $totalLimit = null,
        public int $claimedCount = 0,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
    ) {}

    public function isOpenAt(DateTimeImmutable $now): bool
    {
        return $this->status === BenefitStatus::Published
            && ($this->startsAt === null || $this->startsAt <= $now)
            && ($this->endsAt === null || $this->endsAt > $now);
    }

    public function remaining(): ?int
    {
        return $this->totalLimit === null ? null : max(0, $this->totalLimit - $this->claimedCount);
    }
}
