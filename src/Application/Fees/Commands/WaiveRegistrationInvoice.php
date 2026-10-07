<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Staff waive a registration invoice. */
final readonly class WaiveRegistrationInvoice
{
    public function __construct(
        public int $actorId,
        public int $invoiceId,
        public string $reason,
    ) {}
}
