<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use Application\Payments\Commands\InitiatePayment;
use Domain\Dues\Repositories\DuesInvoiceRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Bus\CommandBus;

final class PayDuesInvoiceHandler
{
    public function __construct(
        private readonly DuesInvoiceRepository $invoices,
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(PayDuesInvoice $command): string
    {
        $invoice = $this->invoices->find($command->invoiceId, forUpdate: true);

        // Someone else's invoice does not exist as far as the caller is concerned.
        if ($invoice === null || $invoice->userId !== $command->userId) {
            throw RuleViolation::notFound('Invoice not found.');
        }

        $invoice->assertPayable();

        $intentId = (string) $this->commands->dispatch(new InitiatePayment(
            purpose: 'dues',
            payableType: 'dues_invoice',
            payableId: (string) $invoice->id(),
            payerUserId: $invoice->userId,
            amountMinor: $invoice->amountMinor,
            currency: $invoice->currency,
            channel: $command->channel,
            msisdn: $command->msisdn,
            idempotencyKey: $command->idempotencyKey,
            description: 'FECAPME dues '.$invoice->year.' ('.$invoice->number.')',
        ));

        $invoice->attachIntent($intentId);
        $this->invoices->save($invoice);

        return $intentId;
    }
}
