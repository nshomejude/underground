<?php

declare(strict_types=1);

namespace Tests\Feature\Governance;

use App\Models\Motion;
use App\Notifications\MotionClosedNotification;
use App\Notifications\MotionOpenedNotification;
use App\Notifications\MotionReminderNotification;
use Application\Governance\Commands\CastVote;
use Application\Governance\Commands\CloseDueMotions;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Governance\Listeners\NotifyMembersMotionOpened;
use Infrastructure\Governance\Listeners\NotifyParticipantsMotionClosed;
use Shared\Bus\CommandBus;

final class MotionListenersTest extends GovernanceTestCase
{
    public function test_the_opened_listener_notifies_eligible_members_once_per_event(): void
    {
        Notification::fake();
        $eligible = $this->voter('Eligible', 'standard-company');
        $affiliate = $this->voter('Affiliate', 'micro-small-enterprise');
        $unverified = $this->voter('Unverified', identity: false);
        $motion = $this->openMotion(['min_tier_rank' => 2]);

        $listener = $this->app->make(NotifyMembersMotionOpened::class);
        $listener('event-1', ['motion_id' => $motion->id]);
        $listener('event-1', ['motion_id' => $motion->id]); // at-least-once redelivery

        Notification::assertSentToTimes($eligible, MotionOpenedNotification::class, 1);
        Notification::assertNotSentTo($affiliate, MotionOpenedNotification::class);
        Notification::assertNotSentTo($unverified, MotionOpenedNotification::class);

        $listener('event-2', ['motion_id' => $motion->id]);
        Notification::assertSentToTimes($eligible, MotionOpenedNotification::class, 2);
    }

    public function test_the_opened_listener_ignores_motions_that_are_no_longer_open(): void
    {
        Notification::fake();
        $this->voter();
        $closed = $this->openMotion(['closes_at' => now()->subMinute()]);

        $this->app->make(NotifyMembersMotionOpened::class)('e', ['motion_id' => $closed->id]);
        $this->app->make(NotifyMembersMotionOpened::class)('e', ['motion_id' => 999999]);

        Notification::assertNothingSent();
    }

    public function test_the_closed_listener_notifies_voters_and_creator_once(): void
    {
        Notification::fake();
        $creator = $this->voter('Creator');
        $voter = $this->voter('Voter');
        $bystander = $this->voter('Bystander');
        $motion = $this->openMotion(['created_by' => $creator->id, 'closes_at' => now()->addHour()]);
        $this->app->make(CommandBus::class)->dispatch(new CastVote($motion->id, $voter->id, 'For'));

        $this->travel(2)->hours();
        $this->app->make(CommandBus::class)->dispatch(new CloseDueMotions);

        $listener = $this->app->make(NotifyParticipantsMotionClosed::class);
        $listener('closed-1', ['motion_id' => $motion->id]);
        $listener('closed-1', ['motion_id' => $motion->id]);

        Notification::assertSentToTimes($voter, MotionClosedNotification::class, 1);
        Notification::assertSentToTimes($creator, MotionClosedNotification::class, 1);
        Notification::assertNotSentTo($bystander, MotionClosedNotification::class);
    }

    public function test_the_relay_delivers_recorded_events_to_the_listeners_and_the_scheduled_command_works(): void
    {
        Notification::fake();
        $voter = $this->voter('Voter');
        $voted = $this->voter('Voted');
        $motion = $this->openMotion(['opens_at' => now()->subDays(3), 'closes_at' => now()->addHours(10)]);
        $this->app->make(CommandBus::class)->dispatch(new CastVote($motion->id, $voted->id, 'For'));
        Motion::query()->whereKey($motion->id)->update(['notified_at' => null]);

        $this->artisan('votes:close-due')->assertSuccessful();
        $this->artisan('outbox:relay')->assertSuccessful();

        Notification::assertSentTo($voter, MotionOpenedNotification::class);
        Notification::assertSentTo($voter, MotionReminderNotification::class);
        Notification::assertNotSentTo($voted, MotionReminderNotification::class);

        $this->artisan('votes:close-due')->assertSuccessful();
        $this->artisan('outbox:relay')->assertSuccessful();
        Notification::assertSentToTimes($voter, MotionOpenedNotification::class, 1);
    }
}
