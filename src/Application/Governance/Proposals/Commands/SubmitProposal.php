<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** The author sends a draft (or a revised proposal) to the membership to gather support. */
final readonly class SubmitProposal
{
    public function __construct(
        public int $proposalId,
        public int $actorId,
    ) {}
}
