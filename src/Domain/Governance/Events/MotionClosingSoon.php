<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

/** Internal event (not part of the public webhook set): an open motion closes within 24 hours. */
final class MotionClosingSoon extends GovernanceEvent
{
    public const TYPE = 'governance.motion.closing-soon.v1';

    public function __construct(
        public readonly int $motionId,
        public readonly string $closesAt,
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
        return null;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['motion_id' => $this->motionId, 'closes_at' => $this->closesAt];
    }
}
