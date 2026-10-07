<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** A supporter takes back their co-signature while the proposal is still gathering support. Returns the count. */
final readonly class WithdrawProposalSupport
{
    public function __construct(
        public int $proposalId,
        public int $actorId,
    ) {}
}
