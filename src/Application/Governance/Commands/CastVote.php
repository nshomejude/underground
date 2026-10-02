<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Cast or change a ballot (one per member per motion). Returns the vote id. */
final readonly class CastVote
{
    public function __construct(
        public int $motionId,
        public int $userId,
        public string $choice,
        public ?string $comment = null,
    ) {}
}
