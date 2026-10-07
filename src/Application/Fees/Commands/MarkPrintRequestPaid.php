<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** A printing payment succeeded (from payments.payment.succeeded.v1). */
final readonly class MarkPrintRequestPaid
{
    public function __construct(
        public int $requestId,
        public string $intentId,
        public int $amountMinor,
        public string $currency,
    ) {}
}
