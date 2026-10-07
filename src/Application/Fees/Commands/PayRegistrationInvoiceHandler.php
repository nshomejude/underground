<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use App\Models\User;
use Application\Payments\Commands\InitiatePayment;
use Domain\Fees\FeeCode;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Bus\CommandBus;

final class PayRegistrationInvoiceHandler
{
    public function __construct(private readonly CommandBus $commands) {}

    public function __invoke(PayRegistrationInvoice $command): string
    {
        $invoice = RegistrationInvoiceRecord::query()->lockForUpdate()->find($command->invoiceId);
        $user = User::query()->find($command->userId);

        if ($invoice === null || $user === null || ! self::owns($invoice, $user)) {
            throw RuleViolation::notFound('Invoice not found.');
        }
        if ($invoice->status !== 'issued') {
            throw RuleViolation::conflict('This invoice is not open for payment.', 'status');
        }

        $intentId = (string) $this->commands->dispatch(new InitiatePayment(
            purpose: FeeCode::PURPOSE_REGISTRATION,
            payableType: FeeCode::PAYABLE_REGISTRATION_INVOICE,
            payableId: (string) $invoice->id,
            payerUserId: $user->id,
            amountMinor: (int) $invoice->amount_minor,
            currency: (string) $invoice->currency,
            channel: $command->channel,
            msisdn: $command->msisdn,
            idempotencyKey: $command->idempotencyKey,
            description: 'FECAPME '.FeeCode::REGISTRATION.' ('.$invoice->number.')',
        ));

        $invoice->update(['intent_id' => $intentId, 'user_id' => $user->id]);

        return $intentId;
    }

    /** Invoices are issued at approval, possibly before the applicant has an account: match by email then. */
    public static function owns(RegistrationInvoiceRecord $invoice, User $user): bool
    {
        return $invoice->user_id !== null
            ? (int) $invoice->user_id === (int) $user->id
            : mb_strtolower((string) $user->email) === (string) $invoice->email;
    }
}
