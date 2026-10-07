<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** A registration payment succeeded (from payments.payment.succeeded.v1). */
final readonly class MarkRegistrationInvoicePaid
{
    public function __construct(
        public int $invoiceId,
        public string $intentId,
        public int $amountMinor,
        public string $currency,
    ) {}
}
