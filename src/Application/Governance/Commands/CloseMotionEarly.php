<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Staff administrators only: end voting now and record the outcome. Returns nothing. */
final readonly class CloseMotionEarly
{
    public function __construct(
        public int $motionId,
        public int $actorId,
        public string $reason,
    ) {}
}
