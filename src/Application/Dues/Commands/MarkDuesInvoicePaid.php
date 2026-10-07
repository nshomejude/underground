<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/** A dues payment succeeded (from payments.payment.succeeded.v1). Handler returns true when the invoice changed. */
final readonly class MarkDuesInvoicePaid
{
    public function __construct(
        public int $invoiceId,
        public string $intentId,
        public int $amountMinor,
        public string $currency,
        /** ISO-8601 */
        public string $paidAt,
    ) {}
}
