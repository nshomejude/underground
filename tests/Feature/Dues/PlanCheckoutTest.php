<?php

declare(strict_types=1);

namespace Tests\Feature\Dues;

use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest;
use App\Models\User;
use App\Services\MemberAccess;
use Application\Plans\Commands\ExpirePlanSubscriptions;
use Application\Plans\Commands\StartPlanCheckout;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;
use Shared\Bus\CommandBus;

final class PlanCheckoutTest extends DuesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlans();
    }

    private function sellOnline(string $tier, int $xaf = 250_000, string $interval = 'year'): MembershipPlan
    {
        $plan = MembershipPlan::query()->where('tier_slug', $tier)->firstOrFail();
        $plan->update(['currency' => 'XAF', 'price_minor' => $xaf, 'billing_interval' => $interval]);

        return $plan;
    }

    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    public function test_plans_without_an_xaf_checkout_price_are_not_sold_online(): void
    {
        $plan = MembershipPlan::query()->where('tier_slug', 'standard-company')->firstOrFail();
        $plan->update(['currency' => 'USD', 'price_minor' => $plan->price_cents]); // what the migration leaves on legacy rows
        $alice = $this->member('Alice', 'micro-small-enterprise');

        try {
            $this->bus()->dispatch(new StartPlanCheckout($alice->id, $plan->id, '+237670000000', null, 'k1'));
            $this->fail('USD plans are not sold online');
        } catch (RuleViolation $e) {
            $this->assertSame('plan_id', $e->field());
        }
        $this->assertSame(0, PlanSubscriptionRecord::query()->count());
    }

    public function test_upgrade_checkout_then_payment_activates_the_subscription_and_auto_approves_the_request(): void
    {
        $this->travelTo('2026-10-07 12:00');
        $target = $this->sellOnline('standard-company');
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $response = $this->actingAs($alice)->post(route('plans.checkout.store', $target->id), ['msisdn' => '690000000']);

        $subscription = PlanSubscriptionRecord::query()->firstOrFail();
        $response->assertRedirect('/payments/'.$subscription->last_intent_id);
        $this->assertSame('pending', $subscription->status);
        $request = PlanChangeRequest::query()->findOrFail($subscription->plan_change_request_id);
        $this->assertSame('pending', $request->status);
        $command = $this->initiatedPayments[0];
        $this->assertSame(['plan_subscription', 'plan_subscription', (string) $subscription->id, 250_000, 'XAF', '+237690000000'],
            [$command->purpose, $command->payableType, $command->payableId, $command->amountMinor, $command->currency, $command->msisdn]);

        // A retry of the same plan reuses the pending request.
        $this->bus()->dispatch(new StartPlanCheckout($alice->id, $target->id, '+237690000000', null, 'retry'));
        $this->assertSame(1, PlanChangeRequest::query()->count());

        $this->captureOutbox();
        $this->publishPayment('succeeded', 'plan_subscription', 'plan_subscription', $subscription->id, (string) $subscription->last_intent_id, 250_000, $alice->id);

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(['2026-10-07', '2027-10-06'], [$subscription->period_start->format('Y-m-d'), $subscription->period_end->format('Y-m-d')]);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNotNull($request->fresh()->applied_at);
        $this->assertSame('standard-company', $this->app->make(MemberAccess::class)->tierSlug($alice->fresh()));

        $activated = $this->recordedEvents('plans.subscription.activated.v1');
        $this->assertCount(1, $activated);
        $this->assertSame([
            'subscription_id' => (string) $subscription->id, 'member_id' => $alice->id, 'plan_id' => $target->id,
            'period_start' => '2026-10-07', 'period_end' => '2027-10-06', 'amount_minor' => 250_000, 'currency' => 'XAF',
            'intent_id' => $subscription->last_intent_id,
        ], $activated[0]['payload']);
        $this->assertCount(1, $this->recordedEvents('plans.plan_change.decided.v1'));
    }

    public function test_paying_again_for_the_current_plan_renews_from_the_end_of_the_running_period(): void
    {
        $this->travelTo('2026-10-07');
        $plan = $this->sellOnline('micro-small-enterprise', 100_000);
        $alice = $this->member('Alice', 'micro-small-enterprise');

        foreach (['first', 'second'] as $key) {
            $intent = (string) $this->bus()->dispatch(new StartPlanCheckout($alice->id, $plan->id, '+237670000000', null, $key));
            $sub = PlanSubscriptionRecord::query()->where('last_intent_id', $intent)->firstOrFail();
            $this->assertNull($sub->plan_change_request_id);
            $this->publishPayment('succeeded', 'plan_subscription', 'plan_subscription', $sub->id, $intent, 100_000, $alice->id);
        }

        $periods = PlanSubscriptionRecord::query()->orderBy('id')->get()
            ->map(fn ($s) => $s->period_start->format('Y-m-d').'..'.$s->period_end->format('Y-m-d'))->all();
        $this->assertSame(['2026-10-07..2027-10-06', '2027-10-07..2028-10-06'], $periods);
        $this->assertSame(0, PlanChangeRequest::query()->count());
    }

    public function test_failed_payments_mark_the_checkout_failed_and_expiry_closes_ended_periods(): void
    {
        $this->travelTo('2026-10-07');
        $plan = $this->sellOnline('micro-small-enterprise', 100_000, 'month');
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $failed = (string) $this->bus()->dispatch(new StartPlanCheckout($alice->id, $plan->id, '+237670000000', null, 'a'));
        $this->publishPayment('failed', 'plan_subscription', 'plan_subscription', PlanSubscriptionRecord::query()->value('id'), $failed, 100_000, $alice->id);
        $this->assertSame('failed', PlanSubscriptionRecord::query()->where('last_intent_id', $failed)->value('status'));

        $ok = (string) $this->bus()->dispatch(new StartPlanCheckout($alice->id, $plan->id, '+237670000000', null, 'b'));
        $sub = PlanSubscriptionRecord::query()->where('last_intent_id', $ok)->firstOrFail();
        $this->publishPayment('succeeded', 'plan_subscription', 'plan_subscription', $sub->id, $ok, 99_999, $alice->id);
        $this->assertSame('pending', $sub->fresh()->status, 'an underpayment does not activate');
        $this->publishPayment('succeeded', 'plan_subscription', 'plan_subscription', $sub->id, $ok, 100_000, $alice->id);
        $this->assertSame('2026-11-06', $sub->fresh()->period_end->format('Y-m-d'));

        $this->travelTo('2026-11-06');
        $this->assertSame(0, $this->bus()->dispatch(new ExpirePlanSubscriptions));
        $this->travelTo('2026-11-07');
        Artisan::call('plans:expire-subscriptions');
        $this->assertSame('expired', $sub->fresh()->status);
    }

    public function test_downgrades_and_non_members_cannot_check_out(): void
    {
        $plan = $this->sellOnline('micro-small-enterprise');
        $bruno = $this->member('Bruno', 'standard-company');
        $outsider = User::factory()->create();

        foreach ([[$bruno->id, 422], [$outsider->id, 403]] as [$userId, $status]) {
            try {
                $this->bus()->dispatch(new StartPlanCheckout($userId, $plan->id, '+237670000000', null, 'k'.$userId));
                $this->fail('expected a rule violation');
            } catch (RuleViolation $e) {
                $this->assertSame($status, $e->status());
            }
        }
        $this->assertSame([], $this->initiatedPayments);
    }

    public function test_the_price_migration_copies_price_cents_verbatim_and_is_reversible(): void
    {
        $migration = require database_path('migrations/2026_10_08_200003_add_price_minor_to_membership_plans.php');
        $migration->down();
        DB::table('membership_plans')->where('tier_slug', 'standard-company')->update(['price_cents' => 12_345]);

        $migration->up();

        $this->assertSame(12_345, (int) MembershipPlan::query()->where('tier_slug', 'standard-company')->value('price_minor'));
        $this->assertNull(MembershipPlan::query()->whereNull('price_cents')->whereNotNull('price_minor')->value('id'));
    }

    public function test_checkout_page_renders_for_members(): void
    {
        $plan = $this->sellOnline('standard-company');
        $alice = $this->listed('Alice', 'micro-small-enterprise');

        $this->actingAs($alice)->get(route('plans.checkout', $plan->id))->assertOk()->assertSee('250 000 FCFA');
    }
}
