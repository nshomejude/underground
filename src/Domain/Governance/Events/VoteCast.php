<?php

declare(strict_types=1);

namespace Domain\Governance\Events;

/**
 * A ballot was cast or changed. Ballot secrecy: for anonymous motions the event carries neither the
 * voter nor the choice (actor id is null); only the running total of ballots.
 */
final class VoteCast extends GovernanceEvent
{
    public const TYPE = 'governance.vote.cast.v1';

    public function __construct(
        public readonly int $motionId,
        public readonly bool $anonymous,
        public readonly int $voterId,
        public readonly string $choice,
        public readonly bool $changed,
        public readonly int $votesTotal,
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
        return $this->anonymous ? null : (string) $this->voterId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $payload = [
            'motion_id' => $this->motionId,
            'anonymous' => $this->anonymous,
            'changed' => $this->changed,
            'votes_total' => $this->votesTotal,
        ];

        return $this->anonymous ? $payload : $payload + ['voter_id' => $this->voterId, 'choice' => $this->choice];
    }
}
