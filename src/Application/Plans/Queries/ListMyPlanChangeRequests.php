<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

/** A member's own plan change requests, newest first, cursor paginated. */
final readonly class ListMyPlanChangeRequests
{
    public function __construct(
        public int $userId,
        public ?string $cursor = null,
        public int $limit = 100,
    ) {}
}
