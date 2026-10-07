<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/** A member expresses interest in someone else's opportunity. The handler returns the response id. */
final readonly class RespondToOpportunity
{
    public function __construct(
        public int $opportunityId,
        public int $responderId,
        public string $message,
    ) {}
}
