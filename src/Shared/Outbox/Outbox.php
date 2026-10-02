<?php

declare(strict_types=1);

namespace Shared\Outbox;

use Illuminate\Support\Facades\DB;
use Shared\Events\DomainEvent;

/**
 * Transactional outbox writer. record() inserts in the CURRENT connection/transaction,
 * so rows exist if and only if the surrounding state change commits.
 */
class Outbox
{
    public function record(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            DB::table('outbox_events')->insert([
                'id' => $event->uuid(),
                'type' => $event->type(),
                'version' => self::versionOf($event->type()),
                'aggregate_type' => $event->aggregateType(),
                'aggregate_id' => $event->aggregateId(),
                'actor_id' => $event->actorId(),
                'payload' => json_encode($event->payload(), JSON_THROW_ON_ERROR),
                'occurred_at' => $event->occurredAt()->format('Y-m-d H:i:s.u'),
                'attempts' => 0,
                'available_at' => null,
            ]);
        }
    }

    /** 'network.connection.accepted.v2' => 2 (1 when unversioned). */
    public static function versionOf(string $type): int
    {
        return preg_match('/\.v(\d+)$/', $type, $m) === 1 ? (int) $m[1] : 1;
    }
}
