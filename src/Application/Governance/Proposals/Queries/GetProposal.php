<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/** One proposal as the viewer may see it (404 for drafts that are not theirs). Returns the detail array. */
final readonly class GetProposal
{
    public function __construct(
        public int $proposalId,
        public int $viewerId,
    ) {}
}
