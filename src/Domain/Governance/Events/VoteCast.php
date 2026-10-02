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
        $payload = [
            'motion_id' => $motionId,
            'anonymous' => $anonymous,
            'changed' => $changed,
            'votes_total' => $votesTotal,
        ];

        parent::__construct(
            (string) $motionId,
            $anonymous ? null : (string) $voterId,
            $anonymous ? $payload : $payload + ['voter_id' => $voterId, 'choice' => $choice],
        );
    }

    public function type(): string
    {
        return self::TYPE;
    }
}
