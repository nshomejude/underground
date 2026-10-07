<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

final readonly class FollowOpportunity
{
    public function __construct(
        public int $opportunityId,
        public int $userId,
        public bool $follow = true,
    ) {}
}
