<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/** The secretariat review queue (excludes drafts): proposals under review first. Returns a paginator of ProposalRecord. */
final readonly class ListProposalsAdmin
{
    /** @param array<string, mixed> $filters status, category, q */
    public function __construct(
        public int $viewerId,
        public array $filters = [],
    ) {}
}
