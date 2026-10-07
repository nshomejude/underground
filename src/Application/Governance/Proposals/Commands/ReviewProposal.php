<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** The secretariat's decision: start_review | needs_changes | reject | accept (reasons required for the first refusals). */
final readonly class ReviewProposal
{
    public function __construct(
        public int $proposalId,
        public int $actorId,
        public string $decision,
        public ?string $reason = null,
    ) {}
}
