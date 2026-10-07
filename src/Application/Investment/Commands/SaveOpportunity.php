<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Create (id null) or update a funding round of the actor's company. Returns the round id. */
final readonly class SaveOpportunity
{
    /** @param array<string, mixed> $data validated OpportunityInput fields */
    public function __construct(
        public int $actorId,
        public array $data,
        public ?int $opportunityId = null,
    ) {}
}
