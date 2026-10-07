<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

/**
 * PUBLIC QUERY for the Voting context: the member proposal a motion was promoted from, if any.
 * Handler returns array{id: int, title: string}|null. Promoted proposals are public to members.
 */
final readonly class ProposalForMotion
{
    public function __construct(public int $motionId) {}
}
