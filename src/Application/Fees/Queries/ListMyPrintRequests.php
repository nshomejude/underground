<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** The member's print requests, newest first (cursor-paginated). */
final readonly class ListMyPrintRequests
{
    public function __construct(
        public int $userId,
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
