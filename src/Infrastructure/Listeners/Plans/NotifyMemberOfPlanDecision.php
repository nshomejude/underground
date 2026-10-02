<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Plans;

use App\Models\PlanChangeRequest;
use App\Notifications\PlanRequestDecidedNotification;
use Domain\Plans\Events\PlanChangeDecided;
use Infrastructure\Listeners\HandlesEventOnce;

/** plans.plan_change.decided.v1: email the member the outcome. */
final class NotifyMemberOfPlanDecision
{
    use HandlesEventOnce;

    public function handle(PlanChangeDecided $event): void
    {
        $this->once($event, function () use ($event): void {
            $request = PlanChangeRequest::query()->with(['toPlan', 'fromPlan', 'user'])->find($event->requestId);

            $request?->user?->notify(new PlanRequestDecidedNotification($request));
        });
    }
}
