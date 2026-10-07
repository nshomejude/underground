<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** One of the member's print requests (404 for anyone else's). */
final readonly class GetMyPrintRequest
{
    public function __construct(
        public int $userId,
        public int $requestId,
    ) {}
}
