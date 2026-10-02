<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Shared\Events\DomainEvent;
use Shared\Events\OutboxEventPublished;

/**
 * Reads the events handlers recorded: from the `outbox_events` table when the core's real outbox is
 * present, else from the stand-in's published events. The single place that knows how.
 */
trait CapturesOutboxEvents
{
    /** @var list<DomainEvent> */
    private array $publishedEvents = [];

    protected function captureOutbox(): void
    {
        $this->publishedEvents = [];
        Event::listen(OutboxEventPublished::class, function (OutboxEventPublished $e): void {
            if ($e->event instanceof DomainEvent) {
                $this->publishedEvents[] = $e->event;
            }
        });
    }

    /** @return list<array{type: string, payload: array<string, mixed>}> */
    protected function recordedEvents(?string $type = null): array
    {
        $rows = [];

        if (Schema::hasTable('outbox_events')) {
            foreach (DB::table('outbox_events')->orderBy('occurred_at')->get() as $row) {
                $name = $row->type.(str_contains((string) $row->type, '.v') ? '' : '.v'.$row->version);
                $rows[] = ['type' => $name, 'payload' => json_decode((string) $row->payload, true) ?: []];
            }
        } else {
            foreach ($this->publishedEvents as $event) {
                $rows[] = ['type' => $event->type(), 'payload' => $event->payload()];
            }
        }

        return array_values(array_filter($rows, fn (array $r) => $type === null || $r['type'] === $type));
    }
}
