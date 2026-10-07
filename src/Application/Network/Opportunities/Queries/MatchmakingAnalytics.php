<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/**
 * Admin matchmaking analytics over a date range (inclusive, Y-m-d): the funnel
 * (matches shown → requests → accepted → opportunities → won deals, value won),
 * per-sector and per-region breakdowns, response times and match quality per
 * score band.
 */
final readonly class MatchmakingAnalytics
{
    public function __construct(
        public string $from,
        public string $to,
        public ?string $sector = null,
        public ?string $region = null,
    ) {}
}
