<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** Open opportunities by other members that fit the viewer's company, best first. */
final readonly class GetMatchedOpportunities
{
    public function __construct(
        public int $viewerId,
        public int $limit = 20,
        public string $surface = 'opportunity_feed',
    ) {}
}
