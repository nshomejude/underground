<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Publish a draft (to: published) or close a round (to: closed, with reason funded|withdrawn). */
final readonly class ChangeOpportunityStatus
{
    public function __construct(
        public int $opportunityId,
        public int $actorId,
        public string $to,
        public ?string $reason = null,
    ) {}
}
