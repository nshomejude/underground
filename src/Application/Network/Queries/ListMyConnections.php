<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The connections hub: one page of the selected list (accepted, received, sent or blocked) plus a count per list. */
final readonly class ListMyConnections
{
    public function __construct(
        public int $viewerId,
        public string $tab = 'connections',
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}
