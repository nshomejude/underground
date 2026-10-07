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

    /**
     * Ownership is the bound user_id. Invoices issued before the applicant had an account are bound
     * when that account verifies the email (BindRegistrationInvoicesOnVerified); until then only a
     * verified account with the same email may claim one. An unverified email never matches.
     */
    public static function owns(RegistrationInvoiceRecord $invoice, User $user): bool
    {
        if ($invoice->user_id !== null) {
            return (int) $invoice->user_id === (int) $user->id;
        }

        return $user->email_verified_at !== null
            && mb_strtolower((string) $user->email) === (string) $invoice->email;
    }
}
