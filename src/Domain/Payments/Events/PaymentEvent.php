<?php

declare(strict_types=1);

namespace Domain\Payments\Events;

use Shared\Events\BaseDomainEvent;

/** Base of the payments.payment.*.v1 events; payloads follow docs/contracts/erp-contracts.md section 4. */
abstract class PaymentEvent extends BaseDomainEvent
{
    public function aggregateType(): string
    {
        return 'payment_intent';
    }
}
