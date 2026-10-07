<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** A motion as the viewer may see it (404 when they may not see it at all). Returns MotionDetail. */
final readonly class GetMotion
{
    public function __construct(
        public int $motionId,
        public int $viewerId,
        public int $page = 1,
    ) {}
}
