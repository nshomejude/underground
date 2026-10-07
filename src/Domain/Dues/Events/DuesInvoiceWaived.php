<?php

declare(strict_types=1);

namespace Domain\Dues\Events;

use Shared\Events\BaseDomainEvent;

/** dues.invoice.waived.v1: invoice_id, member_id, company_id, amount_minor, currency, reason, waived_by. */
final class DuesInvoiceWaived extends BaseDomainEvent
{
    public function type(): string
    {
        return 'dues.invoice.waived.v1';
    }

    public function aggregateType(): string
    {
        return 'dues_invoice';
    }
}
