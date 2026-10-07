<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Network;

use App\Models\Connection;
use App\Notifications\ConnectionAcceptedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/** network.connection.accepted.v1: tell the requester they are now connected. */
final class NotifyRequesterOfAcceptedConnection implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function handle(OutboxEventPublished $published): void
    {
        if ($published->event->type() !== 'network.connection.accepted.v1') {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $connection = Connection::query()->with(['requester', 'addressee'])->find($event->payload()['connection_id'] ?? 0);

            if ($connection === null || ! $connection->isAccepted() || $connection->requester === null) {
                return;
            }

            $connection->requester->notify(new ConnectionAcceptedNotification($connection));
        });
    }
}
