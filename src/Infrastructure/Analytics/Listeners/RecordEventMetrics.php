<?php

declare(strict_types=1);

namespace Infrastructure\Analytics\Listeners;

use Application\Analytics\EventMetrics;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * Aggregates other contexts' outbox events (payments, dues, projects, companies, benefits...)
 * into analytics_daily_events. Idempotent per event uuid, so a replayed event is never counted twice.
 */
final class RecordEventMetrics implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(private readonly EventMetrics $metrics) {}

    public function handle(OutboxEventPublished $published): void
    {
        if (! $this->metrics->tracks($published->event->type(), $published->event->payload())) {
            return;
        }

        $this->once($published, fn (StoredEvent $event) => $this->metrics->record($event));
    }
}
