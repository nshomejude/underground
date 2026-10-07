<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** Staff view of a motion with its audit trail. Returns AdminMotionDetail. */
final readonly class GetMotionAdmin
{
    public function __construct(
        public int $motionId,
        public int $viewerId,
        public int $page = 1,
    ) {}
}
