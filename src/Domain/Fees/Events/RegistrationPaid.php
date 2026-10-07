<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** fees.registration.paid.v1: invoice_id, member_id, amount_minor, currency, intent_id. */
final class RegistrationPaid extends BaseDomainEvent
{
    public function type(): string
    {
        return 'fees.registration.paid.v1';
    }

    public function aggregateType(): string
    {
        return 'registration_invoice';
    }
}
