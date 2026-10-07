<?php

declare(strict_types=1);

namespace Domain\Payments\Events;

/** payments.payment.succeeded.v1: the provider confirmed the money was collected. */
final class PaymentSucceeded extends PaymentEvent
{
    public function type(): string
    {
        return 'payments.payment.succeeded.v1';
    }
}
