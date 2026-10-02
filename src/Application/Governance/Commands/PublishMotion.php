<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Publish a draft motion. Returns nothing. */
final readonly class PublishMotion
{
    public function __construct(
        public int $motionId,
        public int $actorId,
    ) {}
}
