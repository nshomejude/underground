<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** One opportunity as the viewer may see it, with why it fits them. */
final readonly class GetOpportunity
{
    public function __construct(public int $viewerId, public int $opportunityId) {}
}
