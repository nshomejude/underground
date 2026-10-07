<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/**
 * Put an accepted proposal to the vote: creates the motion through the existing CreateMotion command
 * and links it. `$motion` overrides the motion defaults (closes_at, quorum, min_tier_rank, ...). Returns the motion id.
 */
final readonly class PromoteProposal
{
    /** @param array<string, mixed> $motion */
    public function __construct(
        public int $proposalId,
        public int $actorId,
        public array $motion = [],
        public bool $publish = false,
    ) {}
}
