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
 * is flagged failed_at and no longer blocks its aggregate (surface it in admin).
 */
final class RelayOutbox extends Command
{
    protected $signature = 'outbox:relay {--limit=200 : Max rows to examine per run} {--max-attempts= : Attempts before a row is flagged failed}';

    protected $description = 'Publish unpublished outbox events to queued listeners';

    public function handle(Dispatcher $events): int
    {
        $max = (int) ($this->option('max-attempts') ?: config('outbox.max_attempts', 8));
        $rows = DB::table('outbox_events')
            ->whereNull('published_at')->whereNull('failed_at')
            ->orderBy('seq')->limit((int) $this->option('limit'))->get();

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
                $events->dispatch(new OutboxEventPublished($this->hydrate($row)));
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

        $this->components->info("Published {$published} outbox event(s).");

        return self::SUCCESS;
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
