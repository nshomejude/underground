<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** A member pays their registration invoice by mobile money. Returns the payment intent id. */
final readonly class PayRegistrationInvoice
{
    public function __construct(
        public int $userId,
        public int $invoiceId,
        public string $msisdn,
        public ?string $channel,
        public string $idempotencyKey,
    ) {}
}
