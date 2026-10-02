<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Reads the events handlers recorded in the transactional outbox. */
trait CapturesOutboxEvents
{
    protected function captureOutbox(): void
    {
        DB::table('outbox_events')->delete();
    }

    /** @return list<array{type: string, payload: array<string, mixed>, actor_id: ?string}> */
    protected function recordedEvents(?string $type = null): array
    {
        $rows = [];

        foreach (DB::table('outbox_events')->orderBy('occurred_at')->get() as $row) {
            $rows[] = [
                'type' => (string) $row->type,
                'payload' => json_decode((string) $row->payload, true) ?: [],
                'actor_id' => $row->actor_id,
            ];
        }

        return array_values(array_filter($rows, fn (array $r) => $type === null || $r['type'] === $type));
    }
}
