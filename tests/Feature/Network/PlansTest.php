<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest;
use App\Models\User;
use App\Notifications\PlanRequestDecidedNotification;
use App\Notifications\PlanRequestReceivedNotification;
use App\Services\MemberAccess;
use Application\Plans\Commands\DecidePlanChange;
use Application\Plans\Commands\RequestPlanChange;
use Application\Plans\Commands\WithdrawPlanChange;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Shared\Bus\CommandBus;

final class PlansTest extends NetworkTestCase
{
    private function plan(string $tier): MembershipPlan
    {
        return MembershipPlan::query()->where('tier_slug', $tier)->firstOrFail();
    }

    /** Seeded plans carry no price (fees come from the fee catalogue); give one a band to exercise it. */
    private function withBand(string $tier, int $min, int $max): void
    {
        $plan = $this->plan($tier);
        $plan->forceFill(['price_cents' => $min, 'limits' => array_merge($plan->limits ?? [], ['price_max_cents' => $max])])->save();
    }

    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlans();
    }

    public function test_handler_records_the_request_and_the_event_in_one_transaction(): void
    {
        $this->withBand('standard-company', 100_000_00, 1_000_000_00);
        $user = $this->listed('Alice', 'micro-small-enterprise');

        $id = $this->bus()->dispatch(new RequestPlanChange($user->id, $this->plan('standard-company')->id, '  Please upgrade me  '));

        $request = PlanChangeRequest::query()->findOrFail($id);
        $this->assertSame('pending', $request->status);
        $this->assertSame('Please upgrade me', $request->note);
        $this->assertSame($this->plan('micro-small-enterprise')->id, $request->from_plan_id);
        $this->assertSame(100_000_00, (int) $request->amount_cents);

        $row = DB::table('outbox_events')->where('type', 'plans.plan_change.requested.v1')->first();
        $this->assertSame((string) $id, $row->aggregate_id);
        $this->assertSame((string) $user->id, $row->actor_id);
    }

    public function test_rejected_requests_leave_no_trace(): void
    {
        $user = $this->listed('Alice', 'standard-company');
        $bus = $this->bus();

        foreach ([
            [$this->plan('standard-company')->id, 'That is already your plan.'],
            [$this->plan('micro-small-enterprise')->id, 'Downgrades are handled by our team. Please contact us.'],
        ] as [$planId, $message]) {
            try {
                $bus->dispatch(new RequestPlanChange($user->id, $planId));
                $this->fail('expected a rule violation');
            } catch (RuleViolation $e) {
                $this->assertSame($message, $e->getMessage());
                $this->assertSame('plan_id', $e->field());
            }
        }

        $this->assertSame(0, PlanChangeRequest::query()->count());
        $this->assertSame(0, DB::table('outbox_events')->count());
    }

    public function test_only_approved_members_may_request_and_the_fee_must_sit_in_the_band(): void
    {
        $this->withBand('standard-company', 100_000_00, 1_000_000_00);
        $outsider = User::factory()->create();
        try {
            $this->bus()->dispatch(new RequestPlanChange($outsider->id, $this->plan('standard-company')->id));
            $this->fail('expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame('Only approved members can request a plan change.', $e->getMessage());
        }

        $member = $this->listed('Alice', 'micro-small-enterprise');
        try {
            $this->bus()->dispatch(new RequestPlanChange($member->id, $this->plan('standard-company')->id, null, 5_00));
            $this->fail('expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame('amount', $e->field());
        }
    }

    public function test_one_pending_request_at_a_time_and_withdrawal_reopens_the_door(): void
    {
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $target = $this->plan('standard-company')->id;
        $id = $this->bus()->dispatch(new RequestPlanChange($user->id, $target));

        $this->expectViolation(fn () => $this->bus()->dispatch(new RequestPlanChange($user->id, $target)));

        $this->bus()->dispatch(new WithdrawPlanChange($user->id, $id));
        $this->assertSame('withdrawn', PlanChangeRequest::query()->find($id)->status);

        $this->assertIsInt($this->bus()->dispatch(new RequestPlanChange($user->id, $target)));
    }

    public function test_someone_elses_request_cannot_be_withdrawn(): void
    {
        $owner = $this->listed('Alice', 'micro-small-enterprise');
        $other = $this->listed('Bruno', 'micro-small-enterprise');
        $id = $this->bus()->dispatch(new RequestPlanChange($owner->id, $this->plan('standard-company')->id));

        try {
            $this->bus()->dispatch(new WithdrawPlanChange($other->id, $id));
            $this->fail('expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }
        $this->assertSame('pending', PlanChangeRequest::query()->find($id)->status);
    }

    public function test_approval_upgrades_the_member_and_declining_does_not(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $id = $this->bus()->dispatch(new RequestPlanChange($user->id, $this->plan('standard-company')->id));

        $applied = $this->bus()->dispatch(new DecidePlanChange($id, $admin->id, true, '  Welcome  '));

        $this->assertTrue($applied);
        $request = PlanChangeRequest::query()->findOrFail($id);
        $this->assertSame('approved', $request->status);
        $this->assertSame('Welcome', $request->response_note);
        $this->assertNotNull($request->applied_at);
        $this->assertSame('standard-company', $this->app->make(MemberAccess::class)->tierSlug($user->fresh()));
        $this->assertDatabaseHas('outbox_events', ['type' => 'plans.plan_change.decided.v1', 'aggregate_id' => (string) $id]);

        $this->expectViolation(fn () => $this->bus()->dispatch(new DecidePlanChange($id, $admin->id, false)));

        $second = $this->listed('Bruno', 'micro-small-enterprise');
        $declinedId = $this->bus()->dispatch(new RequestPlanChange($second->id, $this->plan('standard-company')->id));
        $this->assertFalse($this->bus()->dispatch(new DecidePlanChange($declinedId, $admin->id, false, 'Not now')));
        $this->assertSame('micro-small-enterprise', $this->app->make(MemberAccess::class)->tierSlug($second->fresh()));
    }

    public function test_notifications_come_from_listeners_after_the_relay_and_only_once(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $id = $this->bus()->dispatch(new RequestPlanChange($user->id, $this->plan('standard-company')->id));

        Notification::assertNothingSent();

        $this->relay();
        Notification::assertSentTo($user, PlanRequestReceivedNotification::class);

        // Redelivery of the same event does nothing more.
        DB::table('outbox_events')->update(['published_at' => null]);
        $this->relay();
        Notification::assertSentToTimes($user, PlanRequestReceivedNotification::class, 1);

        $this->bus()->dispatch(new DecidePlanChange($id, $admin->id, true));
        $this->relay();
        Notification::assertSentTo($user, PlanRequestDecidedNotification::class);
    }

    public function test_member_pages_and_forms_still_work(): void
    {
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $target = $this->plan('standard-company');

        $this->actingAs($user)->get(route('plans.index'))->assertOk()->assertSee($target->name);
        $this->get(route('plans.public'))->assertOk();

        $this->actingAs($user)->post(route('plans.request'), ['plan_id' => $target->id, 'note' => 'Hello'])
            ->assertRedirect(route('plans.requests'));
        $this->get(route('plans.requests'))->assertOk()->assertSee('Withdraw request');

        $this->post(route('plans.request'), ['plan_id' => $target->id])->assertSessionHasErrors('plan_id');

        $request = PlanChangeRequest::query()->firstOrFail();
        $this->actingAs($this->listed('Bruno', 'micro-small-enterprise'))->delete(route('plans.requests.withdraw', $request))->assertNotFound();
        $this->actingAs($user)->delete(route('plans.requests.withdraw', $request))->assertRedirect(route('plans.requests'));
        $this->assertSame('withdrawn', $request->fresh()->status);
    }

    public function test_admin_screens_decide_and_manage_plans(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $id = $this->bus()->dispatch(new RequestPlanChange($user->id, $this->plan('standard-company')->id));
        $request = PlanChangeRequest::query()->findOrFail($id);

        $this->actingAs($admin)->get(route('admin.plan-requests.index'))->assertOk();
        $this->get(route('admin.plan-requests.show', $request))->assertOk();
        $this->post(route('admin.plan-requests.approve', $request), ['response_note' => 'ok'])->assertRedirect(route('admin.plan-requests.show', $request));
        $this->assertSame('approved', $request->fresh()->status);
        $this->post(route('admin.plan-requests.decline', $request))->assertSessionHasErrors('response_note');

        $this->get(route('admin.plans.index'))->assertOk();
        $unused = MembershipPlan::factory()->create();
        $this->delete(route('admin.plans.destroy', $unused))->assertRedirect();
        $this->assertNull(MembershipPlan::query()->find($unused->id));

        $busy = $this->plan('institutional-partner');
        PlanChangeRequest::factory()->create(['to_plan_id' => $busy->id, 'status' => 'pending']);
        $this->delete(route('admin.plans.destroy', $busy))->assertSessionHasErrors('plan');
    }

    public function test_plans_api_lists_plans_and_manages_requests(): void
    {
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $target = $this->plan('standard-company');

        $this->getJson('/api/v1/plans', $this->keyFor($user, ['directory:read']))->assertStatus(403);
        $this->getJson('/api/v1/plans', $this->keyFor($user, ['plans:read']))
            ->assertOk()->assertJsonPath('meta.rank', 1)->assertJsonPath('meta.current_plan_id', $this->plan('micro-small-enterprise')->id)
            ->assertJsonCount(5, 'data');

        $this->postJson('/api/v1/plan-requests', ['plan_id' => $target->id], $this->keyFor($user, ['plans:read']))->assertStatus(403);
        $id = $this->postJson('/api/v1/plan-requests', ['plan_id' => $target->id, 'note' => 'via API'], $this->keyFor($user, ['plans:write']))
            ->assertCreated()->json('data.id');

        $this->postJson('/api/v1/plan-requests', ['plan_id' => $target->id], $this->keyFor($user, ['plans:write']))
            ->assertStatus(422)->assertJsonStructure(['errors' => ['plan_id']]);

        $this->getJson('/api/v1/plan-requests', $this->keyFor($user, ['plans:read']))
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.status', 'pending');

        $this->deleteJson("/api/v1/plan-requests/{$id}", [], $this->keyFor($this->listed('Bruno', 'micro-small-enterprise'), ['plans:write']))->assertStatus(404);
        $this->deleteJson("/api/v1/plan-requests/{$id}", [], $this->keyFor($user, ['plans:write']))->assertNoContent();
        $this->assertSame('withdrawn', PlanChangeRequest::query()->find($id)->status);
    }

    private function expectViolation(callable $call): void
    {
        try {
            $call();
            $this->fail('expected a rule violation');
        } catch (RuleViolation) {
            $this->addToAssertionCount(1);
        }
    }
}
