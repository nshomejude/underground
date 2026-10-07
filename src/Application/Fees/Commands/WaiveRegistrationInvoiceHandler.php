<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeesGuard;
use Domain\Fees\Events\RegistrationWaived;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Outbox\Outbox;

final class WaiveRegistrationInvoiceHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(WaiveRegistrationInvoice $command): void
    {
        $this->guard->assertAdmin($command->actorId);
        $reason = trim($command->reason);
        if ($reason === '') {
            throw RuleViolation::invalid('A reason is required.', 'reason');
        }

        $invoice = RegistrationInvoiceRecord::query()->lockForUpdate()->find($command->invoiceId)
            ?? throw RuleViolation::notFound('Invoice not found.');
        if ($invoice->status !== 'issued') {
            throw RuleViolation::conflict('Only open invoices can be waived.', 'status');
        }

        $invoice->update(['status' => 'waived', 'waived_by' => $command->actorId, 'waived_reason' => mb_substr($reason, 0, 500)]);
        $this->guard->history('registration_invoice', $invoice->id, 'waived', 'issued', 'waived', $command->actorId, $reason);
        $this->outbox->record(new RegistrationWaived((string) $invoice->id, (string) $command->actorId, [
            'invoice_id' => (string) $invoice->id, 'member_id' => $invoice->user_id, 'reason' => mb_substr($reason, 0, 500),
        ]));
    }
}
