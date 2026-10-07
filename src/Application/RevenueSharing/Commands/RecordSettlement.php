<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Commands;

/**
 * Records a transfer from FECAPME's collecting account to a beneficiary (Opesware):
 * reduces its outstanding balance and posts Dr payable / Cr bank|mtn|orange|cash.
 * Returns the settlement id.
 */
final readonly class RecordSettlement
{
    public function __construct(
        public int $actorId,
        public string $beneficiary,
        public int $amountMinor,
        public string $settledOn,
        public string $reference,
        public string $method,
        public ?string $proofPath = null,
        public ?string $proofName = null,
        public ?string $notes = null,
        public string $currency = 'XAF',
    ) {}
}
