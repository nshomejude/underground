<?php

declare(strict_types=1);

namespace Domain\Payments\Events;

/** payments.payment.initiated.v1: a collection was started. */
final class PaymentInitiated extends PaymentEvent
{
    public function type(): string
    {
        return 'payments.payment.initiated.v1';
    }
}
