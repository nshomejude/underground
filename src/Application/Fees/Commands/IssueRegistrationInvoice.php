<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Issue the one-time registration fee invoice for an approved application. Returns the invoice id, or null when the tier has no registration fee. */
final readonly class IssueRegistrationInvoice
{
    public function __construct(
        public string $applicationReference,
    ) {}
}
