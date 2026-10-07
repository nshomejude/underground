<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/**
 * Opportunities the viewer may see, newest first, cursor-paginated.
 * Filters: mine (bool), type, sector, region, status (own postings only), q.
 */
final readonly class ListOpportunities
{
    /** @param  array<string, mixed>  $filters */
    public function __construct(
        public int $viewerId,
        public array $filters = [],
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
