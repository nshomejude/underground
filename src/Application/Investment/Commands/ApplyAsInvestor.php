<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** A user asks FECAPME to verify them as an investor (status goes back to pending for review). */
final readonly class ApplyAsInvestor
{
    public function __construct(
        public int $userId,
        public string $kind,
        public ?string $organisation = null,
        public ?string $bio = null,
    ) {}
}
