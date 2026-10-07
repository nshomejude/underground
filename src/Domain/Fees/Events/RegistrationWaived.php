<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** fees.registration.waived.v1 (audit): invoice_id, member_id, reason. */
final class RegistrationWaived extends BaseDomainEvent
{
    public function type(): string
    {
        return 'fees.registration.waived.v1';
    }

    public function aggregateType(): string
    {
        return 'registration_invoice';
    }
}
