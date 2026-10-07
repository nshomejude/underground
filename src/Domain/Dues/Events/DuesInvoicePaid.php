<?php

declare(strict_types=1);

namespace Domain\Dues\Events;

use Shared\Events\BaseDomainEvent;

/** dues.invoice.paid.v1: invoice_id, member_id, company_id, amount_minor, currency, intent_id, paid_at. */
final class DuesInvoicePaid extends BaseDomainEvent
{
    public function type(): string
    {
        return 'dues.invoice.paid.v1';
    }

    public function aggregateType(): string
    {
        return 'dues_invoice';
    }
}
