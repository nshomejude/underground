<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The member directory for the web UI: filtered, sorted and paginated, with the viewer's top matches. */
final readonly class SearchDirectory
{
    /**
     * @param  array{q: string, sector: list<string>, role: string, tier: string, country: string, open: bool, company: bool, sort: string}  $filters
     * @param  array<string, mixed>  $queryParams  carried into pagination links
     */
    public function __construct(
        public int $viewerId,
        public array $filters,
        public bool $hasActiveFilters,
        public int $page,
        public string $path,
        public array $queryParams = [],
    ) {}
}
