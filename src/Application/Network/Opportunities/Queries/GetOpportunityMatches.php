<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** Companies that fit one of the viewer's own opportunities, with the reasons. */
final readonly class GetOpportunityMatches
{
    public function __construct(
        public int $viewerId,
        public int $opportunityId,
        public int $limit = 20,
        public string $surface = 'opportunity_matches',
    ) {}
}
