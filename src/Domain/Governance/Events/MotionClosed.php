<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

/** Voting ended and the outcome was recorded (by the clock, or early by a staff administrator). */
final class MotionClosed extends GovernanceEvent
{
    public const TYPE = 'governance.motion.closed.v1';

    public function __construct(
        public readonly int $motionId,
        public readonly ?int $actorUserId,
        public readonly string $status,
        public readonly string $outcome,
        public readonly int $voters,
        public readonly bool $closedEarly,
        public readonly string $closedAt,
    ) {
        parent::__construct((string) $motionId, $actorUserId === null ? null : (string) $actorUserId, [
            'motion_id' => $motionId,
            'status' => $status,
            'outcome' => $outcome,
            'voters' => $voters,
            'closed_early' => $closedEarly,
            'closed_at' => $closedAt,
        ]);
    }

    public function type(): string
    {
        return self::TYPE;
    }
}
