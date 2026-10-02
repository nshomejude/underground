<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Cancel a draft or open motion. Returns nothing. */
final readonly class CancelMotion
{
    public function __construct(
        public int $motionId,
        public int $actorId,
        public ?string $reason = null,
    ) {}
}
