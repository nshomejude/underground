<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\MembershipPlan;
use Application\Plans\Commands\DecidePlanChange;
use Application\Plans\Commands\RequestPlanChange;
use Domain\Plans\PlanChangeRequest;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Bus\CommandBus;

final class PlanChangeConcurrencyTest extends NetworkTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlans();
    }

    public function test_the_database_allows_only_one_pending_request_per_member(): void
    {
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $target = MembershipPlan::query()->where('tier_slug', 'standard-company')->firstOrFail();
        $repository = $this->app->make(PlanChangeRequestRepository::class);

        $repository->save(new PlanChangeRequest(null, $user->id, null, $target->id, PlanChangeRequest::PENDING, null, null));

        try {
            $repository->save(new PlanChangeRequest(null, $user->id, null, $target->id, PlanChangeRequest::PENDING, null, null));
            $this->fail('expected a conflict');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertSame(1, \App\Models\PlanChangeRequest::query()->where('user_id', $user->id)->count());
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $user = $this->listed('Alice', 'micro-small-enterprise');
        $admin = $this->listed('Ada');
        $bus = $this->app->make(CommandBus::class);
        $id = $bus->dispatch(new RequestPlanChange($user->id, MembershipPlan::query()->where('tier_slug', 'standard-company')->firstOrFail()->id, null));

        $bus->dispatch(new DecidePlanChange($id, $admin->id, false, null));

        try {
            $bus->dispatch(new DecidePlanChange($id, $admin->id, true, null));
            $this->fail('expected a conflict');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertSame('declined', \App\Models\PlanChangeRequest::query()->findOrFail($id)->status);
    }
}
