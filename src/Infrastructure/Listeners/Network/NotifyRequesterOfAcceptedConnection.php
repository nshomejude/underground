<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Network;

use App\Models\Connection;
use App\Notifications\ConnectionAcceptedNotification;
use Domain\Network\Events\ConnectionAccepted;
use Infrastructure\Listeners\HandlesEventOnce;

/** network.connection.accepted.v1: tell the requester they are now connected. */
final class NotifyRequesterOfAcceptedConnection
{
    use HandlesEventOnce;

    public function handle(ConnectionAccepted $event): void
    {
        $this->once($event, function () use ($event): void {
            $connection = Connection::query()->with(['requester', 'addressee'])->find($event->connectionId);

            if ($connection === null || ! $connection->isAccepted() || $connection->requester === null) {
                return;
            }

            $connection->requester->notify(new ConnectionAcceptedNotification($connection));
        });
    }
}
