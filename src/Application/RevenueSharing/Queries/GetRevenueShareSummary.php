<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/** Totals for a period: collected, share per beneficiary, settled, outstanding, breakdowns by purpose and channel. */
final readonly class GetRevenueShareSummary
{
    public function __construct(public int $actorId, public string $from, public string $to) {}
}
