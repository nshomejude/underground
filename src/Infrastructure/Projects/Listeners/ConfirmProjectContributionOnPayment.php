<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Listeners;

use Application\Projects\Commands\ConfirmContribution;
use Application\Projects\Commands\FailContribution;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Bus\CommandBus;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * payments.payment.succeeded.v1 / failed.v1 with purpose project_contribution and payable_type project:
 * confirm (or fail) the contribution. Idempotent twice over: per event uuid here, and per intent in the handler.
 */
final class ConfirmProjectContributionOnPayment implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(private readonly CommandBus $bus) {}

    public function handle(OutboxEventPublished $published): void
    {
        $type = $published->event->type();
        if (! in_array($type, ['payments.payment.succeeded.v1', 'payments.payment.failed.v1'], true)) {
            return;
        }

        $p = $published->event->payload();
        if (($p['purpose'] ?? null) !== 'project_contribution' || ($p['payable_type'] ?? null) !== 'project') {
            return;
        }

        $this->once($published, function (StoredEvent $event) use ($p, $type): void {
            if ($type === 'payments.payment.failed.v1') {
                $this->bus->dispatch(new FailContribution((string) $p['intent_id']));

                return;
            }

            $this->bus->dispatch(new ConfirmContribution(
                intentId: (string) $p['intent_id'],
                projectId: (int) $p['payable_id'],
                memberId: isset($p['member_id']) ? (int) $p['member_id'] : null,
                amountMinor: (int) $p['amount_minor'],
                currency: (string) ($p['currency'] ?? 'XAF'),
                confirmedAt: (string) ($p['succeeded_at'] ?? $event->occurredAt()->format(DATE_ATOM)),
            ));
        });
    }
}
