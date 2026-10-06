<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Network;

use App\Models\Connection;
use App\Notifications\ConnectionRequestedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/** network.connection.requested.v1: tell the addressee someone wants to connect or collaborate. */
final class NotifyAddresseeOfConnectionRequest implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function handle(OutboxEventPublished $published): void
    {
        if ($published->event->type() !== 'network.connection.requested.v1') {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $connection = Connection::query()->with(['requester', 'addressee'])->find($event->payload()['connection_id'] ?? 0);

            // Withdrawn (deleted) or answered before this ran: nothing left to announce.
            if ($connection === null || ! $connection->isPending() || $connection->addressee === null) {
                return;
            }

            $connection->addressee->notify(new ConnectionRequestedNotification($connection));
        });
    }
}
