<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Dues;

use Application\Dues\Commands\MarkDuesInvoicePaid;
use Application\Payments\Commands\FlagUnappliedPayment;
use Application\Plans\Commands\ActivatePlanSubscription;
use Application\Plans\Commands\FailPlanCheckout;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Shared\Bus\CommandBus;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * payments.payment.succeeded.v1 / failed.v1 for our purposes: settle dues invoices,
 * activate (or fail) plan checkouts. Idempotent per event; the commands are idempotent too.
 */
final class ApplyPaymentOutcome implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    private const SUCCEEDED = 'payments.payment.succeeded.v1';

    private const FAILED = 'payments.payment.failed.v1';

    public function __construct(private readonly CommandBus $commands) {}

    public function handle(OutboxEventPublished $published): void
    {
        $type = $published->event->type();
        if ($type !== self::SUCCEEDED && $type !== self::FAILED) {
            return;
        }

        $p = $published->event->payload();
        $target = ($p['purpose'] ?? null).'/'.($p['payable_type'] ?? null);
        if (! in_array($target, ['dues/dues_invoice', 'plan_subscription/plan_subscription'], true)) {
            return;
        }

        $this->once($published, function (StoredEvent $event) use ($type, $target, $p): void {
            $id = (int) ($p['payable_id'] ?? 0);
            $intent = (string) ($p['intent_id'] ?? '');

            try {
                match (true) {
                    $type === self::SUCCEEDED && $target === 'dues/dues_invoice' => $this->commands->dispatch(new MarkDuesInvoicePaid(
                        $id, $intent, (int) ($p['amount_minor'] ?? 0), (string) ($p['currency'] ?? ''), (string) ($p['succeeded_at'] ?? $event->occurredAt()->format(DATE_ATOM)),
                    )),
                    $type === self::SUCCEEDED => $this->commands->dispatch(new ActivatePlanSubscription(
                        $id, $intent, (int) ($p['amount_minor'] ?? 0), (string) ($p['currency'] ?? ''),
                    )),
                    $target === 'plan_subscription/plan_subscription' => $this->commands->dispatch(new FailPlanCheckout($id, $intent)),
                    default => null, // a failed dues payment leaves the invoice open
                };
            } catch (RuleViolation $violation) {
                // A payment that cannot settle (already paid, amount/currency mismatch, closed invoice) needs a human:
                // retrying won't help. A succeeded one goes to the reconciliation queue, flagged for refund (M1).
                Log::warning('Payment outcome could not be applied.', ['event' => $event->uuid(), 'intent_id' => $intent, 'reason' => $violation->getMessage()]);
                if ($type === self::SUCCEEDED) {
                    $this->commands->dispatch(new FlagUnappliedPayment($p, $violation->getMessage()));
                }
            }
        });
    }
}
