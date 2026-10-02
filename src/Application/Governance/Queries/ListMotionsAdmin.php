<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** Staff list of all motions, filtered and paginated. Returns Illuminate\Pagination\LengthAwarePaginator<Motion>. */
final readonly class ListMotionsAdmin
{
    /** @param array<string, mixed> $filters status, kind, q */
    public function __construct(
        public array $filters = [],
        public int $perPage = 25,
    ) {}
}
