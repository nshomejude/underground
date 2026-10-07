<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** A member in good standing co-signs a proposal (idempotent). Returns the supporter count. */
final readonly class SupportProposal
{
    public function __construct(
        public int $proposalId,
        public int $actorId,
    ) {}
}
