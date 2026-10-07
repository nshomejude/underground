<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\RevenueSharing;

use Application\RevenueSharing\Services\Allocator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * payments.payment.succeeded.v1 => allocation rows; payments.payment.refunded.v1 =>
 * proportional reversing rows. Idempotent per event uuid (processed_events) and,
 * for a payment, per intent (a re-emitted payment is never allocated twice).
 */
final class AllocateRevenueFromPayment implements ShouldQueue
{
    use IdempotentListener;

    private const TYPES = ['payments.payment.succeeded.v1', 'payments.payment.refunded.v1'];

    public string $queue = 'outbox';

    public function __construct(private readonly Allocator $allocator) {}

    public function shouldQueue(OutboxEventPublished $published): bool
    {
        return in_array($published->event->type(), self::TYPES, true);
    }

    public function handle(OutboxEventPublished $published): void
    {
        if (! $this->shouldQueue($published)) {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $event->type() === 'payments.payment.succeeded.v1'
                ? $this->allocator->allocate($event->uuid(), $event->payload(), $event->occurredAt())
                : $this->allocator->reverse($event->uuid(), $event->payload(), $event->occurredAt());
        });
    }
}
