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
        parent::__construct();
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function aggregateId(): string
    {
        return (string) $this->motionId;
    }

    public function actorId(): ?string
    {
        return $this->actorUserId === null ? null : (string) $this->actorUserId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'motion_id' => $this->motionId,
            'status' => $this->status,
            'outcome' => $this->outcome,
            'voters' => $this->voters,
            'closed_early' => $this->closedEarly,
            'closed_at' => $this->closedAt,
        ];
    }
}
