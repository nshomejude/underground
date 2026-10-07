<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/**
 * Proposals a member may see, newest first. Filters: status, category, sector, q (title/problem search),
 * mine (authored by the viewer), supported (co-signed by the viewer).
 * Returns ['items' => list<array>, 'hasMore' => bool].
 */
final readonly class ListProposals
{
    /** @param array<string, mixed> $filters */
    public function __construct(
        public int $viewerId,
        public array $filters = [],
        public int $limit = 25,
        public ?int $beforeId = null,
    ) {}
}
