<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use DateTimeImmutable;
use Domain\Dues\Repositories\DuesInvoiceRepository;
use Shared\Outbox\Outbox;
use Throwable;

final class MarkDuesInvoicePaidHandler
{
    public function __construct(
        private readonly DuesInvoiceRepository $invoices,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(MarkDuesInvoicePaid $command): bool
    {
        $invoice = $this->invoices->find($command->invoiceId, forUpdate: true);
        if ($invoice === null) {
            return false;
        }

        try {
            $paidAt = new DateTimeImmutable($command->paidAt);
        } catch (Throwable) {
            $paidAt = now()->toDateTimeImmutable();
        }

        if (! $invoice->markPaid($command->intentId, $command->amountMinor, $command->currency, $paidAt)) {
            return false;
        }

        $this->invoices->save($invoice);
        $this->outbox->record(...$invoice->releaseEvents());

        return true;
    }
}
