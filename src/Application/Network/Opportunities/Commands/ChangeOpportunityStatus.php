<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/** The owner closes (filled) or withdraws an open opportunity. */
final readonly class ChangeOpportunityStatus
{
    /** @param  'closed'|'withdrawn'  $status */
    public function __construct(
        public int $opportunityId,
        public int $actorId,
        public string $status,
    ) {}
}
