<?php

declare(strict_types=1);

namespace Domain\Dues\Events;

use Shared\Events\BaseDomainEvent;

/** dues.invoice.issued.v1: invoice_id, member_id, company_id, year, amount_minor, currency, due_date. */
final class DuesInvoiceIssued extends BaseDomainEvent
{
    public function type(): string
    {
        return 'dues.invoice.issued.v1';
    }

    public function aggregateType(): string
    {
        return 'dues_invoice';
    }
}
