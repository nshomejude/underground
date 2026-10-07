<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** Deals the viewer is a party to, newest first; optionally one stage. */
final readonly class ListDeals
{
    public function __construct(
        public int $viewerId,
        public ?string $stage = null,
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
