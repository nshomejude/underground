<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** fees.registration.invoiced.v1: invoice_id, member_id, amount_minor, currency, application_reference, tier. */
final class RegistrationInvoiced extends BaseDomainEvent
{
    public function type(): string
    {
        return 'fees.registration.invoiced.v1';
    }

    public function aggregateType(): string
    {
        return 'registration_invoice';
    }
}
