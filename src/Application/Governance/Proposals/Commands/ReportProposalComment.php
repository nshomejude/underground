<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** Flag a comment for the moderators (once per member). Enough reports hide it pending review. */
final readonly class ReportProposalComment
{
    public function __construct(
        public int $proposalId,
        public int $commentId,
        public int $actorId,
        public ?string $reason = null,
    ) {}
}
