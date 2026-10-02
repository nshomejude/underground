<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\Outbox;
use Shared\Outbox\StoredEvent;
use Tests\Feature\Shared\Fixtures\Thing;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/Fixtures.php';

final class OutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_writes_a_row_with_version_and_payload(): void
    {
        $event = new Thing('t1', 'actor-9', ['k' => 'v']);
        $this->app->make(Outbox::class)->record($event);

        $row = DB::table('outbox_events')->first();
        $this->assertSame($event->uuid(), $row->id);
        $this->assertSame('test.thing.created.v1', $row->type);
        $this->assertSame(1, (int) $row->version);
        $this->assertSame('thing', $row->aggregate_type);
        $this->assertSame('t1', $row->aggregate_id);
        $this->assertSame('actor-9', $row->actor_id);
        $this->assertSame(['k' => 'v'], json_decode($row->payload, true));
        $this->assertNull($row->published_at);
        $this->assertSame(0, (int) $row->attempts);
    }

    public function test_events_are_rolled_back_with_the_surrounding_transaction(): void
    {
        try {
            DB::transaction(function (): void {
                $this->app->make(Outbox::class)->record(new Thing('t1'), new Thing('t2'));
                throw new \RuntimeException('abort');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, DB::table('outbox_events')->count());

        DB::transaction(fn () => $this->app->make(Outbox::class)->record(new Thing('t3')));
        $this->assertSame(1, DB::table('outbox_events')->count());
    }

    public function test_relay_publishes_in_order_and_stamps_published_at_once(): void
    {
        $outbox = $this->app->make(Outbox::class);
        $events = [new Thing('A'), new Thing('B'), new Thing('A'), new Thing('B')];
        $outbox->record(...$events);

        $seen = [];
        Event::listen(OutboxEventPublished::class, function (OutboxEventPublished $e) use (&$seen): void {
            $seen[] = $e->event->uuid();
        });

        $this->artisan('outbox:relay')->assertSuccessful();

        $this->assertSame(array_map(fn ($e) => $e->uuid(), $events), $seen);
        $this->assertSame(0, DB::table('outbox_events')->whereNull('published_at')->count());

        $this->artisan('outbox:relay')->assertSuccessful();
        $this->assertCount(4, $seen, 'published rows are not re-published');
    }

    public function test_failure_blocks_only_its_aggregate_and_retries_with_backoff(): void
    {
        $a1 = new Thing('A');
        $a2 = new Thing('A');
        $b1 = new Thing('B');
        $this->app->make(Outbox::class)->record($a1, $a2, $b1);

        $seen = [];
        $fail = true;
        Event::listen(OutboxEventPublished::class, function (OutboxEventPublished $e) use (&$seen, &$fail, $a1): void {
            if ($e->event->uuid() === $a1->uuid() && $fail) {
                throw new \RuntimeException('listener down');
            }
            $seen[] = $e->event->uuid();
        });

        $this->artisan('outbox:relay')->assertSuccessful();

        $this->assertSame([$b1->uuid()], $seen, 'A2 must not overtake the failing A1');
        $row = DB::table('outbox_events')->where('id', $a1->uuid())->first();
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNotNull($row->available_at);
        $this->assertNull($row->failed_at);

        // Still in backoff: nothing for aggregate A is attempted.
        $this->artisan('outbox:relay')->assertSuccessful();
        $this->assertSame(1, (int) DB::table('outbox_events')->where('id', $a1->uuid())->value('attempts'));

        // Backoff elapsed and listener recovered: A1 then A2, in order.
        $fail = false;
        DB::table('outbox_events')->update(['available_at' => now()->subSecond()]);
        $this->artisan('outbox:relay')->assertSuccessful();
        $this->assertSame([$b1->uuid(), $a1->uuid(), $a2->uuid()], $seen);
    }

    public function test_permanent_failure_is_flagged_and_no_longer_blocks(): void
    {
        $a1 = new Thing('A');
        $a2 = new Thing('A');
        $this->app->make(Outbox::class)->record($a1, $a2);

        $seen = [];
        Event::listen(OutboxEventPublished::class, function (OutboxEventPublished $e) use (&$seen, $a1): void {
            if ($e->event->uuid() === $a1->uuid()) {
                throw new \RuntimeException('poison');
            }
            $seen[] = $e->event->uuid();
        });

        $this->artisan('outbox:relay', ['--max-attempts' => 1])->assertSuccessful();

        $row = DB::table('outbox_events')->where('id', $a1->uuid())->first();
        $this->assertNotNull($row->failed_at);
        $this->assertStringContainsString('poison', $row->last_error);
        $this->assertSame([$a2->uuid()], $seen, 'a flagged row no longer blocks its aggregate');
    }

    public function test_idempotent_listener_processes_each_event_once_even_on_redelivery(): void
    {
        $listener = new class
        {
            use IdempotentListener;

            public int $runs = 0;

            public function handle(OutboxEventPublished $e): bool
            {
                return $this->once($e, function (StoredEvent $event): void {
                    $this->runs++;
                });
            }
        };

        $this->app->make(Outbox::class)->record($event = new Thing('A'));
        Event::listen(OutboxEventPublished::class, fn (OutboxEventPublished $e) => $listener->handle($e));
        $this->artisan('outbox:relay');

        // Redelivery of the same event (at-least-once): rewind the row and relay again.
        DB::table('outbox_events')->update(['published_at' => null]);
        $this->artisan('outbox:relay');

        $this->assertSame(1, $listener->runs);
        $this->assertSame(1, DB::table('processed_events')->where('event_id', $event->uuid())->count());
    }

    public function test_idempotent_listener_failure_leaves_no_processed_marker(): void
    {
        $listener = new class
        {
            use IdempotentListener;

            public function handle(OutboxEventPublished $e): void
            {
                $this->once($e, fn () => throw new \RuntimeException('fail'));
            }
        };

        $this->app->make(Outbox::class)->record($event = new Thing('A'));

        try {
            $listener->handle(new OutboxEventPublished(new StoredEvent(
                $event->uuid(), 't.v1', 1, 'thing', 'A', null, [], new \DateTimeImmutable,
            )));
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, DB::table('processed_events')->count());
    }
}
