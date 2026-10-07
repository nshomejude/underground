<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** A member's own matchmaking numbers over a date range (inclusive, Y-m-d). */
final readonly class MyMatchmakingStats
{
    public function __construct(
        public int $viewerId,
        public string $from,
        public string $to,
    ) {}
}
