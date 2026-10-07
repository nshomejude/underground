<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Application\RevenueSharing\Services\RevenueShareReports;

final class GetRevenueShareSummaryHandler
{
    public function __construct(private readonly RevenueShareAccess $access, private readonly RevenueShareReports $reports) {}

    /** @return array<string, mixed> */
    public function __invoke(GetRevenueShareSummary $query): array
    {
        $viewer = $this->access->viewer($query->actorId);
        [$from, $to] = Period::of($query->from, $query->to);

        return $this->reports->summary($from, $to, $viewer['beneficiary_id']);
    }
}
