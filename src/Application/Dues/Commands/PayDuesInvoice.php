<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/**
 * The member starts paying one of their open invoices by mobile money.
 * Handler returns the payment intent id (the payer then follows /payments/{id}).
 */
final readonly class PayDuesInvoice
{
    public function __construct(
        public int $userId,
        public int $invoiceId,
        public string $msisdn,
        public ?string $channel,
        public string $idempotencyKey,
    ) {}
}
