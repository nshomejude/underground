<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Fees;

use Application\Fees\Commands\MarkPrintRequestPaid;
use Application\Fees\Commands\MarkRegistrationInvoicePaid;
use Application\Payments\Commands\FlagUnappliedPayment;
use Domain\Fees\FeeCode;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Shared\Bus\CommandBus;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * payments.payment.succeeded.v1 for the fees purposes: settle registration invoices and
 * print requests. A failed payment leaves them open for another attempt. Idempotent per event.
 */
final class ApplyFeePaymentOutcome implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(private readonly CommandBus $commands) {}

    public function handle(OutboxEventPublished $published): void
    {
        if ($published->event->type() !== 'payments.payment.succeeded.v1') {
            return;
        }

        $p = $published->event->payload();
        $target = ($p['purpose'] ?? null).'/'.($p['payable_type'] ?? null);
        $known = [
            FeeCode::PURPOSE_REGISTRATION.'/'.FeeCode::PAYABLE_REGISTRATION_INVOICE,
            FeeCode::PURPOSE_CERTIFICATE_PRINTING.'/'.FeeCode::PAYABLE_PRINT_REQUEST,
            FeeCode::PURPOSE_CARD_PRINTING.'/'.FeeCode::PAYABLE_PRINT_REQUEST,
        ];
        if (! in_array($target, $known, true)) {
            return;
        }

        $this->once($published, function (StoredEvent $event) use ($target, $known, $p): void {
            $id = (int) ($p['payable_id'] ?? 0);
            $intent = (string) ($p['intent_id'] ?? '');
            $amount = (int) ($p['amount_minor'] ?? 0);
            $currency = (string) ($p['currency'] ?? '');

            try {
                $this->commands->dispatch($target === $known[0]
                    ? new MarkRegistrationInvoicePaid($id, $intent, $amount, $currency)
                    : new MarkPrintRequestPaid($id, $intent, $amount, $currency));
            } catch (RuleViolation $violation) {
                Log::warning('Fee payment could not be applied.', ['event' => $event->uuid(), 'intent_id' => $intent, 'reason' => $violation->getMessage()]);
                // Money was collected but cannot settle anything: reconciliation queue, flagged for refund (M1).
                $this->commands->dispatch(new FlagUnappliedPayment($p, $violation->getMessage()));
            }
        });
    }
}
