<?php

declare(strict_types=1);

namespace Domain\Payments\Events;

/** payments.payment.refunded.v1: money was returned to the payer. */
final class PaymentRefunded extends PaymentEvent
{
    public function type(): string
    {
        return 'payments.payment.refunded.v1';
    }
}
