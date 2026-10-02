<?php

declare(strict_types=1);

namespace Shared\Outbox;

use Illuminate\Support\Facades\DB;
use Shared\Events\OutboxEventPublished;

/**
 * Use in a queued listener:
 *
 *   public function handle(OutboxEventPublished $e): void {
 *       $this->once($e, fn (StoredEvent $event) => ...);
 *   }
 *
 * The work runs at most once per (event uuid, listener class). The processed marker
 * and the work's DB writes share a transaction, so a failing run is retried cleanly.
 * Non-DB side effects (mail, HTTP) are still at-least-once.
 */
trait IdempotentListener
{
    /** @param callable(StoredEvent): void $work  @return bool true if it ran, false if already processed */
    protected function once(OutboxEventPublished $published, callable $work): bool
    {
        return DB::transaction(function () use ($published, $work): bool {
            $inserted = DB::table('processed_events')->insertOrIgnore([
                'event_id' => $published->event->uuid(),
                'listener' => static::class,
                'processed_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $work($published->event);

            return true;
        });
    }
}
