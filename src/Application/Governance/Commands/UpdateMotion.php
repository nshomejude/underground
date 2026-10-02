<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Edit a draft (or a published motion nobody has voted on); optionally publish a draft. Returns the motion id. */
final readonly class UpdateMotion
{
    public function __construct(
        public int $motionId,
        public int $actorId,
        public array $data,
        public bool $publish = false,
    ) {}
}
