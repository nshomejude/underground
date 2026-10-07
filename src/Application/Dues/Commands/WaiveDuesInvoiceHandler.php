<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use Domain\Dues\Repositories\DuesInvoiceRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class WaiveDuesInvoiceHandler
{
    public function __construct(
        private readonly DuesInvoiceRepository $invoices,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(WaiveDuesInvoice $command): void
    {
        $invoice = $this->invoices->find($command->invoiceId, forUpdate: true)
            ?? throw RuleViolation::notFound('Invoice not found.');

        $invoice->waive($command->adminId, $command->reason);
        $this->invoices->save($invoice);
        $this->outbox->record(...$invoice->releaseEvents());
    }
}
