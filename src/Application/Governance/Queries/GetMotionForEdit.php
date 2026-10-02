<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** The motion to put in the edit form (403 unless the actor may edit it). Returns App\Models\Motion. */
final readonly class GetMotionForEdit
{
    public function __construct(
        public int $motionId,
        public int $actorId,
    ) {}
}
