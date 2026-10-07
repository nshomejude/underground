<?php

declare(strict_types=1);

namespace Domain\RevenueSharing;

use DateTimeImmutable;

/**
 * Port to the general ledger. The split is posted on logical accounts:
 *   allocation  Dr operator_revenue_share / Cr <beneficiary payable>   (reversal: mirror)
 *   settlement  Dr <beneficiary payable>  / Cr <bank|mtn_clearing|orange_clearing|cash>
 * Returns the ledger entry id, or null when nothing is posted.
 */
interface RevenueLedger
{
    /** @param array<string, int> $payables logical payable account => signed amount (negative = reversal) */
    public function postAllocation(string $sourceId, array $payables, string $currency, DateTimeImmutable $date, string $description, ?int $memberId): ?int;

    public function postSettlement(int $settlementId, string $payableAccount, int $amount, string $currency, string $method, DateTimeImmutable $date, string $reference, ?int $actorId): ?int;
}
