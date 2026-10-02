<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

/** A motion became open for voting (published and its opening time reached). */
final class MotionOpened extends GovernanceEvent
{
    public const TYPE = 'governance.motion.opened.v1';

    public function __construct(
        public readonly int $motionId,
        public readonly ?int $actorUserId,
        public readonly string $title,
        public readonly string $kind,
        public readonly int $minTierRank,
        public readonly bool $anonymous,
        public readonly string $opensAt,
        public readonly string $closesAt,
    ) {
        parent::__construct((string) $motionId, $actorUserId === null ? null : (string) $actorUserId, [
            'motion_id' => $motionId,
            'title' => $title,
            'kind' => $kind,
            'min_tier_rank' => $minTierRank,
            'anonymous' => $anonymous,
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
        ]);
    }

    public function type(): string
    {
        return self::TYPE;
    }
}
