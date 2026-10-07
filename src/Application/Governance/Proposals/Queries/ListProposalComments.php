<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/** The discussion on a proposal, oldest first (cursor = after id). Hidden bodies are withheld from members. */
final readonly class ListProposalComments
{
    public function __construct(
        public int $proposalId,
        public int $viewerId,
        public int $limit = 50,
        public ?int $afterId = null,
    ) {}
}
