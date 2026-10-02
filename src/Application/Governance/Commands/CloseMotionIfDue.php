<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Close one motion if its closing time has passed. Returns whether it was closed now. */
final readonly class CloseMotionIfDue
{
    public function __construct(public int $motionId) {}
}
