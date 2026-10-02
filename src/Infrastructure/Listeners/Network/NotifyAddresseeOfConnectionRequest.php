<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Network;

use App\Models\Connection;
use App\Notifications\ConnectionRequestedNotification;
use Domain\Network\Events\ConnectionRequested;
use Infrastructure\Listeners\HandlesEventOnce;

/** network.connection.requested.v1: tell the addressee someone wants to connect or collaborate. */
final class NotifyAddresseeOfConnectionRequest
{
    use HandlesEventOnce;

    public function handle(ConnectionRequested $event): void
    {
        $this->once($event, function () use ($event): void {
            $connection = Connection::query()->with(['requester', 'addressee'])->find($event->connectionId);

            // Withdrawn (deleted) or answered before this ran: nothing left to announce.
            if ($connection === null || ! $connection->isPending() || $connection->addressee === null) {
                return;
            }

            $connection->addressee->notify(new ConnectionRequestedNotification($connection));
        });
    }
}
