<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/** Staff forgive an open invoice, with a mandatory reason. */
final readonly class WaiveDuesInvoice
{
    public function __construct(public int $invoiceId, public int $adminId, public string $reason) {}
}
