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
            'title' => $this->title,
            'kind' => $this->kind,
            'min_tier_rank' => $this->minTierRank,
            'anonymous' => $this->anonymous,
            'opens_at' => $this->opensAt,
            'closes_at' => $this->closesAt,
        ];
    }
}
