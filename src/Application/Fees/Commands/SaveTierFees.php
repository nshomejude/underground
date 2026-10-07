<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Staff set a tier's registration fee and (optionally) its membership fee for a year (written to the dues schedule). */
final readonly class SaveTierFees
{
    public function __construct(
        public int $actorId,
        public string $tierSlug,
        public int $registrationFeeMinor,
        public ?int $membershipFeeMinor,
        public int $year,
    ) {}
}
