<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/**
 * The opportunity owner accepts or declines an expression of interest. Accepting
 * opens a deal (stage "contacted") between the two members; the handler then
 * returns the deal id, or null on decline.
 */
final readonly class DecideOpportunityResponse
{
    public function __construct(
        public int $opportunityId,
        public int $responseId,
        public int $actorId,
        public bool $accept,
    ) {}
}
