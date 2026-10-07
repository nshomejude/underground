<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** Staff hide a comment (with a reason) or restore it. */
final readonly class ModerateProposalComment
{
    public function __construct(
        public int $proposalId,
        public int $commentId,
        public int $actorId,
        public bool $hide,
        public ?string $reason = null,
    ) {}
}
