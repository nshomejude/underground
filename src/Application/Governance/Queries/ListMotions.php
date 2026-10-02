<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/**
 * A page of motions for the API, newest first, continuing before `$beforeId`.
 * `$bucket`: open (default), decided or mine (own drafts and scheduled motions).
 * Returns array{motions: Collection<Motion>, myVotes: Collection<int, string>, hasMore: bool}.
 */
final readonly class ListMotions
{
    public function __construct(
        public int $viewerId,
        public string $bucket = 'open',
        public int $limit = 25,
        public ?int $beforeId = null,
    ) {}
}
