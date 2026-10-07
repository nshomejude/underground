<?php

declare(strict_types=1);

namespace Tests\Feature\Governance;

use App\Models\Motion;
use App\Models\MotionEvent;
use App\Models\Vote;
use Application\Governance\Commands\AnnounceMotionLifecycle;
use Application\Governance\Commands\CancelMotion;
use Application\Governance\Commands\CastVote;
use Application\Governance\Commands\CloseDueMotions;
use Application\Governance\Commands\CloseMotionEarly;
use Application\Governance\Commands\CreateMotion;
use Application\Governance\Commands\PublishMotion;
use Application\Governance\Commands\UpdateMotion;
use Application\Governance\Queries\GetMotion;
use Application\Governance\Queries\ListMotions;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Illuminate\Database\QueryException;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class VotingHandlersTest extends GovernanceTestCase
{
    private function commands(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    private function queries(): QueryBus
    {
        return $this->app->make(QueryBus::class);
    }

    private function assertViolation(int $status, callable $act): void
    {
        try {
            $act();
        } catch (MotionRuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());

            return;
        }

        $this->fail('Expected a MotionRuleViolation.');
    }

    public function test_a_member_votes_once_and_the_event_is_recorded(): void
    {
        $voter = $this->voter();
        $motion = $this->openMotion(['allow_change' => false]);

        $voteId = $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'For', 'agreed'));

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'motion_id' => $motion->id, 'user_id' => $voter->id, 'choice' => 'For', 'comment' => 'agreed']);
        $events = $this->recordedEvents('governance.vote.cast.v1');
        $this->assertCount(1, $events);
        $this->assertSame(['motion_id' => $motion->id, 'anonymous' => false, 'changed' => false, 'votes_total' => 1, 'voter_id' => $voter->id, 'choice' => 'For'], $events[0]['payload']);

        $this->assertViolation(409, fn () => $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'Against')));
        $this->assertSame(1, Vote::query()->where('motion_id', $motion->id)->count());
    }

    public function test_changing_a_vote_keeps_a_single_row_when_the_motion_allows_it(): void
    {
        $voter = $this->voter();
        $motion = $this->openMotion(['allow_change' => true]);

        $first = $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'For'));
        $second = $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'Against'));

        $this->assertSame($first, $second);
        $this->assertSame(1, Vote::query()->where('motion_id', $motion->id)->count());
        $this->assertSame('Against', Vote::query()->findOrFail($first)->choice);
        $this->assertTrue($this->recordedEvents('governance.vote.cast.v1')[1]['payload']['changed']);
    }

    public function test_the_database_rejects_a_second_ballot_for_the_same_member(): void
    {
        $voter = $this->voter();
        $motion = $this->openMotion();
        Vote::factory()->create(['motion_id' => $motion->id, 'user_id' => $voter->id]);

        $this->expectException(QueryException::class);
        Vote::factory()->create(['motion_id' => $motion->id, 'user_id' => $voter->id]);
    }

    public function test_anonymous_ballots_leave_no_trace_of_who_chose_what(): void
    {
        $voter = $this->voter();
        $motion = $this->openMotion(['anonymous' => true, 'show_results' => 'live']);

        $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'Against', 'my private reason'));
        $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'For'));

        $this->assertNull(Vote::query()->where('user_id', $voter->id)->value('comment'));
        foreach (MotionEvent::query()->where('motion_id', $motion->id)->whereIn('event', ['vote_cast', 'vote_changed'])->get() as $audit) {
            $this->assertNull($audit->user_id);
            $this->assertStringNotContainsString('For', json_encode($audit->data) ?: '');
            $this->assertStringNotContainsString('Against', json_encode($audit->data) ?: '');
        }
        foreach ($this->recordedEvents('governance.vote.cast.v1') as $event) {
            $this->assertArrayNotHasKey('voter_id', $event['payload']);
            $this->assertArrayNotHasKey('choice', $event['payload']);
        }

        $admin = $this->admin();
        $admin->forceFill(['email_verified_at' => now()])->save();
        $detail = $this->queries()->ask(new GetMotion($motion->id, $admin->id));
        $this->assertTrue($detail->voters->isEmpty());
    }

    public function test_eligibility_and_state_rules_block_a_ballot(): void
    {
        $affiliate = $this->voter('Affiliate', 'micro-small-enterprise');
        $unverified = $this->voter('Unverified', identity: false);
        $voter = $this->voter();

        $this->assertViolation(403, fn () => $this->commands()->dispatch(new CastVote($this->openMotion(['min_tier_rank' => 2])->id, $affiliate->id, 'For')));
        $this->assertViolation(403, fn () => $this->commands()->dispatch(new CastVote($this->openMotion()->id, $unverified->id, 'For')));
        $this->assertViolation(409, fn () => $this->commands()->dispatch(new CastVote($this->openMotion(['opens_at' => now()->addDay()])->id, $voter->id, 'For')));
        $this->assertViolation(409, fn () => $this->commands()->dispatch(new CastVote($this->openMotion(['closes_at' => now()->subMinute()])->id, $voter->id, 'For')));
        $this->assertViolation(409, fn () => $this->commands()->dispatch(new CastVote($this->openMotion(['status' => Motion::CANCELLED])->id, $voter->id, 'For')));
        $this->assertViolation(422, fn () => $this->commands()->dispatch(new CastVote($this->openMotion()->id, $voter->id, 'Maybe')));
        $this->assertViolation(404, fn () => $this->commands()->dispatch(new CastVote(999999, $voter->id, 'For')));
        $this->assertSame(0, Vote::query()->count());
    }

    public function test_weighted_motions_count_a_vote_by_tier_rank(): void
    {
        $sovereign = $this->voter('Sov', 'institutional-partner');
        $motion = $this->openMotion(['weighted' => true]);

        $id = $this->commands()->dispatch(new CastVote($motion->id, $sovereign->id, 'For'));

        $this->assertSame(3, (int) Vote::query()->findOrFail($id)->weight);
    }

    public function test_results_stay_sealed_until_close_and_are_live_when_configured(): void
    {
        $voter = $this->voter();
        $sealed = $this->openMotion();
        $live = $this->openMotion(['show_results' => 'live']);
        $this->commands()->dispatch(new CastVote($sealed->id, $voter->id, 'For'));
        $this->commands()->dispatch(new CastVote($live->id, $voter->id, 'For'));

        $this->assertNull($this->queries()->ask(new GetMotion($sealed->id, $voter->id))->tally);
        $this->assertSame(1, $this->queries()->ask(new GetMotion($live->id, $voter->id))->tally['counts']['For']);
    }

    public function test_creating_a_motion_checks_the_creator_and_publishing_opens_it(): void
    {
        $creator = $this->voter();
        $affiliate = $this->voter('Aff', 'micro-small-enterprise');
        $data = [
            'title' => 'Adopt the new charter', 'summary' => null, 'body' => null, 'kind' => 'decision', 'min_tier_rank' => 2,
            'choices' => ['For', 'Against', 'Abstain'], 'quorum' => 3, 'pass_threshold' => 60,
            'show_results' => 'after_close', 'opens_at' => null, 'closes_at' => now()->addDays(5),
        ];

        $this->assertViolation(403, fn () => $this->commands()->dispatch(new CreateMotion($affiliate->id, $data)));

        $draftId = $this->commands()->dispatch(new CreateMotion($creator->id, $data));
        $this->assertSame(Motion::DRAFT, Motion::query()->findOrFail($draftId)->status);
        $this->assertSame([], $this->recordedEvents('governance.motion.opened.v1'));

        $this->commands()->dispatch(new PublishMotion($draftId, $creator->id));
        $motion = Motion::query()->findOrFail($draftId);
        $this->assertSame(Motion::OPEN, $motion->status);
        $this->assertNotNull($motion->notified_at);
        $this->assertCount(1, $this->recordedEvents('governance.motion.opened.v1'));
        $this->assertSame(['created', 'published'], MotionEvent::query()->where('motion_id', $draftId)->orderBy('id')->pluck('event')->all());

        $this->assertViolation(409, fn () => $this->commands()->dispatch(new PublishMotion($draftId, $creator->id)));
    }

    public function test_the_vote_window_is_enforced_when_publishing(): void
    {
        $creator = $this->voter();
        $base = [
            'title' => 'Adopt the new charter', 'kind' => 'decision', 'min_tier_rank' => 1, 'choices' => [], 'quorum' => 1, 'show_results' => 'after_close',
        ];

        $this->assertViolation(422, fn () => $this->commands()->dispatch(new CreateMotion($creator->id, $base + ['closes_at' => now()->addMinutes(30)], true)));
        $this->assertViolation(422, fn () => $this->commands()->dispatch(new CreateMotion($creator->id, $base + ['closes_at' => now()->addDays(120)], true)));
    }

    public function test_a_motion_scheduled_for_later_is_announced_by_the_sweep_once_it_opens(): void
    {
        $creator = $this->voter();
        $motionId = $this->commands()->dispatch(new CreateMotion($creator->id, [
            'title' => 'Scheduled motion', 'kind' => 'decision', 'min_tier_rank' => 1, 'choices' => [], 'quorum' => 1, 'show_results' => 'after_close',
            'opens_at' => now()->addHours(2), 'closes_at' => now()->addDays(3),
        ], true));

        $this->assertSame([], $this->recordedEvents('governance.motion.opened.v1'));
        $this->assertSame(['opened' => 0, 'reminders' => 0, 'outcomes' => 0], $this->commands()->dispatch(new AnnounceMotionLifecycle));

        $this->travel(3)->hours();
        $this->assertSame(1, $this->commands()->dispatch(new AnnounceMotionLifecycle)['opened']);
        $this->assertSame(0, $this->commands()->dispatch(new AnnounceMotionLifecycle)['opened']);
        $this->assertCount(1, $this->recordedEvents('governance.motion.opened.v1'));
        $this->assertNotNull(Motion::query()->findOrFail($motionId)->notified_at);
    }

    public function test_the_sweep_flags_a_closing_soon_reminder_once_for_long_motions_only(): void
    {
        $long = $this->openMotion(['opens_at' => now()->subDays(3), 'closes_at' => now()->addHours(10)]);
        $short = $this->openMotion(['opens_at' => now()->subHours(5), 'closes_at' => now()->addHours(10)]);

        $this->assertSame(1, $this->commands()->dispatch(new AnnounceMotionLifecycle)['reminders']);
        $this->assertSame(0, $this->commands()->dispatch(new AnnounceMotionLifecycle)['reminders']);

        $events = $this->recordedEvents('governance.motion.closing-soon.v1');
        $this->assertCount(1, $events);
        $this->assertSame($long->id, $events[0]['payload']['motion_id']);
        $this->assertNotNull($short->fresh()->reminder_sent_at);
    }

    public function test_due_motions_close_with_a_recorded_outcome_and_event(): void
    {
        $voter = $this->voter();
        $motion = $this->openMotion(['quorum' => 1, 'closes_at' => now()->addHour()]);
        $this->commands()->dispatch(new CastVote($motion->id, $voter->id, 'For'));

        $this->assertSame(0, $this->commands()->dispatch(new CloseDueMotions));

        $this->travel(2)->hours();
        $this->assertSame(1, $this->commands()->dispatch(new CloseDueMotions));
        $this->assertSame(0, $this->commands()->dispatch(new CloseDueMotions));

        $motion->refresh();
        $this->assertSame(Motion::PASSED, $motion->status);
        $this->assertSame('passed', $motion->outcome);
        $this->assertNotNull($motion->closed_notified_at);
        $this->assertSame('passed', $motion->result['outcome']);
        $closed = $this->recordedEvents('governance.motion.closed.v1');
        $this->assertCount(1, $closed);
        $this->assertSame(['motion_id' => $motion->id, 'status' => 'passed', 'outcome' => 'passed', 'voters' => 1, 'closed_early' => false], array_diff_key($closed[0]['payload'], ['closed_at' => 1]));
    }

    public function test_only_staff_can_close_early_and_the_reason_is_kept(): void
    {
        $admin = $this->admin();
        $member = $this->voter();
        $motion = $this->openMotion();

        $this->assertViolation(403, fn () => $this->commands()->dispatch(new CloseMotionEarly($motion->id, $member->id, 'because')));

        $this->commands()->dispatch(new CloseMotionEarly($motion->id, $admin->id, 'Done early'));
        $motion->refresh();
        $this->assertTrue($motion->isDecided());
        $this->assertTrue($motion->result['closed_early']);
        $this->assertSame('Done early', $motion->result['reason']);
        $this->assertViolation(409, fn () => $this->commands()->dispatch(new CloseMotionEarly($motion->id, $admin->id, 'again')));
    }

    public function test_edit_and_cancel_follow_the_policy(): void
    {
        $creator = $this->voter();
        $other = $this->voter('Other');
        $admin = $this->admin();
        $data = [
            'title' => 'Edited title here', 'kind' => 'decision', 'min_tier_rank' => 1, 'choices' => [], 'quorum' => 2,
            'pass_threshold' => 50, 'show_results' => 'after_close', 'closes_at' => now()->addDays(2),
        ];

        $motion = $this->openMotion(['created_by' => $creator->id]);
        $this->commands()->dispatch(new UpdateMotion($motion->id, $creator->id, $data));
        $this->assertSame('Edited title here', $motion->fresh()->title);

        $this->assertViolation(403, fn () => $this->commands()->dispatch(new UpdateMotion($motion->id, $other->id, $data)));

        $this->commands()->dispatch(new CastVote($motion->id, $other->id, 'For'));
        $this->assertViolation(403, fn () => $this->commands()->dispatch(new UpdateMotion($motion->id, $creator->id, $data)));
        $this->assertViolation(403, fn () => $this->commands()->dispatch(new CancelMotion($motion->id, $creator->id)));

        $this->commands()->dispatch(new CancelMotion($motion->id, $admin->id, 'Withdrawn'));
        $this->assertSame(Motion::CANCELLED, $motion->fresh()->status);
        $this->assertSame('Withdrawn', $motion->fresh()->cancel_reason);
    }

    public function test_listing_buckets_and_cursor_paging(): void
    {
        $voter = $this->voter();
        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = $this->openMotion(['title' => "Open motion {$i}"])->id;
        }
        $this->openMotion(['min_tier_rank' => 3])->update(['min_tier_rank' => 3]);
        $this->openMotion(['status' => Motion::DRAFT, 'created_by' => $voter->id, 'published_at' => null]);

        $first = $this->queries()->ask(new ListMotions($voter->id, 'open', 2));
        $this->assertCount(2, $first['motions']);
        $this->assertTrue($first['hasMore']);

        $second = $this->queries()->ask(new ListMotions($voter->id, 'open', 2, $first['motions']->last()->id));
        $this->assertGreaterThanOrEqual(1, $second['motions']->count());

        $this->assertCount(1, $this->queries()->ask(new ListMotions($voter->id, 'mine'))['motions']);
        $this->assertViolation(422, fn () => $this->queries()->ask(new ListMotions($voter->id, 'bogus')));
    }
}
