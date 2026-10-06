<?php

declare(strict_types=1);

namespace Shared\Console;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;
use Throwable;

/**
 * Publishes unpublished outbox rows, in insertion order per aggregate, as
 * OutboxEventPublished. A row that fails (or is in backoff) blocks later rows of the
 * SAME aggregate for the run, preserving per-aggregate order. After max attempts the row
 * is flagged failed_at and no longer blocks its aggregate (see outbox:failed / outbox:retry).
 */
final class RelayOutbox extends Command
{
    protected $signature = 'outbox:relay
        {--limit=500 : Max rows to examine per batch}
        {--max-attempts= : Attempts before a row is flagged failed}
        {--loop : Keep relaying every second instead of running once}
        {--max-seconds=55 : With --loop, stop after this many seconds}';

    protected $description = 'Publish unpublished outbox events to queued listeners';

    public function handle(Dispatcher $events): int
    {
        $max = (int) ($this->option('max-attempts') ?: config('outbox.max_attempts', 8));
        $limit = (int) $this->option('limit');
        $deadline = microtime(true) + (int) $this->option('max-seconds');

        do {
            $published = DB::transaction(fn (): int => $this->relayBatch($events, $max, $limit));
            $this->components->info("Published {$published} outbox event(s).");
        } while ($this->option('loop') && microtime(true) + 1 < $deadline && $this->pause());

        return self::SUCCESS;
    }

    /**
     * Claims a batch (FOR UPDATE SKIP LOCKED, so concurrent relays never take the same row)
     * and publishes it. Each dispatch runs in a savepoint so a failing listener leaves no writes.
     */
    private function relayBatch(Dispatcher $events, int $max, int $limit): int
    {
        $rows = DB::table('outbox_events')
            ->whereNull('published_at')->whereNull('failed_at')
            ->orderBy('seq')->limit($limit)
            ->when(DB::getDriverName() !== 'sqlite', fn ($q) => $q->lock('FOR UPDATE SKIP LOCKED'))
            ->get();

        $blocked = [];
        $published = 0;

        foreach ($rows as $row) {
            $aggregate = $row->aggregate_type.':'.$row->aggregate_id;

            if (isset($blocked[$aggregate])) {
                continue;
            }
            if ($row->available_at !== null && $row->available_at > now()->format('Y-m-d H:i:s')) {
                $blocked[$aggregate] = true;

                continue;
            }

            try {
                DB::transaction(fn () => $events->dispatch(new OutboxEventPublished($this->hydrate($row))));
            } catch (Throwable $e) {
                $attempts = $row->attempts + 1;
                $permanent = $attempts >= $max;
                DB::table('outbox_events')->where('seq', $row->seq)->update([
                    'attempts' => $attempts,
                    'last_error' => mb_substr($e::class.': '.$e->getMessage(), 0, 1000),
                    'failed_at' => $permanent ? now() : null,
                    'available_at' => $permanent ? null : now()->addSeconds(self::backoff($attempts)),
                ]);
                if (! $permanent) {
                    $blocked[$aggregate] = true;
                }
                report($e);

                continue;
            }

            DB::table('outbox_events')->where('seq', $row->seq)->update([
                'published_at' => now(),
                'attempts' => $row->attempts + 1,
                'available_at' => null,
                'last_error' => null,
            ]);
            $published++;
        }

        return $published;
    }

    private function pause(): bool
    {
        sleep(1);

        return true;
    }

    public static function backoff(int $attempts): int
    {
        return min(3600, 5 * (2 ** max(0, $attempts - 1)));
    }

    private function hydrate(object $row): StoredEvent
    {
        return new StoredEvent(
            uuid: $row->id,
            type: $row->type,
            version: (int) $row->version,
            aggregateType: $row->aggregate_type,
            aggregateId: $row->aggregate_id,
            actorId: $row->actor_id,
            payload: json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR),
            occurredAt: new DateTimeImmutable($row->occurred_at),
        );
    }
}
