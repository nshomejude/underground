<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Open a motion (draft, or published straight away). `$data` is the normalised motion form (see MotionAttributes). Returns the motion id. */
final readonly class CreateMotion
{
    public function __construct(
        public int $actorId,
        public array $data,
        public bool $publish = false,
    ) {}
}
