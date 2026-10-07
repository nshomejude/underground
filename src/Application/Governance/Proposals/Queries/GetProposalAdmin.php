<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/** Staff view of a proposal: the record, supporters, all comments (hidden included) and the audit history. */
final readonly class GetProposalAdmin
{
    public function __construct(
        public int $proposalId,
        public int $viewerId,
    ) {}
}
