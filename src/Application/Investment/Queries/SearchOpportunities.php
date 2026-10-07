<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** Published rounds the viewer may see, filtered, cursor-paginated (newest first). */
final readonly class SearchOpportunities
{
    /** @param array{q?: ?string, instrument?: ?string, stage?: ?string, sector?: ?string, region?: ?string, min_amount?: ?int, max_amount?: ?int, following?: bool} $filters */
    public function __construct(
        public int $viewerId,
        public array $filters = [],
        public ?string $cursor = null,
        public ?int $limit = null,
    ) {}
}
