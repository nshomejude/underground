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
        parent::__construct((string) $motionId, null, ['motion_id' => $motionId, 'closes_at' => $closesAt]);
    }

    public function type(): string
    {
        return self::TYPE;
    }
}
