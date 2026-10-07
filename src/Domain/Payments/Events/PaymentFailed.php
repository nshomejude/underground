<?php

declare(strict_types=1);

namespace Domain\Payments\Events;

/** payments.payment.failed.v1: the collection failed, was declined or expired. */
final class PaymentFailed extends PaymentEvent
{
    public function type(): string
    {
        return 'payments.payment.failed.v1';
    }
}
