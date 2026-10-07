<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeesGuard;
use Domain\Fees\Events\RegistrationPaid;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Outbox\Outbox;

final class MarkRegistrationInvoicePaidHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(MarkRegistrationInvoicePaid $command): void
    {
        $invoice = RegistrationInvoiceRecord::query()->lockForUpdate()->find($command->invoiceId)
            ?? throw RuleViolation::notFound('Invoice not found.');

        if ($invoice->status === 'paid') {
            if ((string) $invoice->intent_id === $command->intentId) {
                return; // a repeated settlement
            }

            // Another payment already settled it: this one is a double charge (M1).
            throw RuleViolation::conflict('This invoice was already paid by another payment.', 'status');
        }
        if ($invoice->status !== 'issued') {
            throw RuleViolation::conflict('A '.$invoice->status.' invoice cannot be paid.', 'status');
        }
        if ($command->amountMinor !== (int) $invoice->amount_minor || strtoupper($command->currency) !== $invoice->currency) {
            throw RuleViolation::invalid('The payment does not match the invoice amount.', 'amount_minor');
        }

        $invoice->update(['status' => 'paid', 'paid_at' => now(), 'intent_id' => $command->intentId]);
        $this->guard->history('registration_invoice', $invoice->id, 'paid', 'issued', 'paid', null, $command->intentId);
        $this->outbox->record(new RegistrationPaid((string) $invoice->id, null, [
            'invoice_id' => (string) $invoice->id,
            'member_id' => $invoice->user_id,
            'amount_minor' => (int) $invoice->amount_minor,
            'currency' => (string) $invoice->currency,
            'intent_id' => $command->intentId,
        ]));
    }
}
