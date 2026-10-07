<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** Expressions of interest on one of the viewer's own opportunities. */
final readonly class ListOpportunityResponses
{
    public function __construct(
        public int $viewerId,
        public int $opportunityId,
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
