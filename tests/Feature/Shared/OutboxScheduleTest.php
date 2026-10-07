<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

final class OutboxScheduleTest extends TestCase
{
    public function test_the_relay_is_scheduled_by_default(): void
    {
        $this->assertTrue($this->relayIsScheduled());
    }

    public function test_the_relay_is_not_scheduled_when_a_dedicated_worker_runs_it(): void
    {
        config(['outbox.schedule' => false]);

        $this->assertFalse($this->relayIsScheduled());
    }

    private function relayIsScheduled(): bool
    {
        $this->app->forgetInstance(Schedule::class);
        $schedule = $this->app->make(Schedule::class);

        return collect($schedule->events())
            ->contains(fn (Event $event): bool => str_contains((string) $event->command, 'outbox:relay'));
    }
}
