<?php

declare(strict_types=1);

namespace Application\Analytics\Queries;

/**
 * One analytics section (membership | governance | network | finance | api) over a date range.
 * Only staff admins and partner-tier members (rank 3) may read it.
 */
final readonly class GetAnalytics
{
    public const SECTIONS = ['membership', 'governance', 'network', 'finance', 'api'];

    public function __construct(
        public string $section,
        public string $from,
        public string $to,
        public int $actorId,
    ) {}
}
