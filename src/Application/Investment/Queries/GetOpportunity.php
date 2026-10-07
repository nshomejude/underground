<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** One round as the viewer may see it (data room and interests only when allowed). */
final readonly class GetOpportunity
{
    public function __construct(
        public int $opportunityId,
        public int $viewerId,
    ) {}
}
