<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** A verified investor expresses interest in a published round, optionally asking for the data room. Returns the interest id. */
final readonly class ExpressInterest
{
    public function __construct(
        public int $opportunityId,
        public int $investorId,
        public bool $wantsDocuments = false,
        public ?int $ticketMinor = null,
        public ?string $message = null,
    ) {}
}
