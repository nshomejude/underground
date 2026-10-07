<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/**
 * A succeeded payment that its consumer could not apply (invoice already paid by another payment,
 * amount mismatch, closed payable). Opens a reconciliation exception flagged for refund so a human
 * deals with it; a log line alone would let a double charge go unnoticed (M1).
 */
final readonly class FlagUnappliedPayment
{
    /** @param array<string, mixed> $payment the payments.payment.succeeded.v1 payload */
    public function __construct(
        public array $payment,
        public string $reason,
    ) {}
}
