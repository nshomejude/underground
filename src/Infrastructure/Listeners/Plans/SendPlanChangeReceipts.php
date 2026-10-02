<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Plans;

use App\Models\PlanChangeRequest;
use App\Notifications\PlanRequestReceivedNotification;
use App\Notifications\PlanRequestStaffNotification;
use Domain\Plans\Events\PlanChangeRequested;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Listeners\HandlesEventOnce;

/** plans.plan_change.requested.v1: email the member a receipt and tell staff. */
final class SendPlanChangeReceipts
{
    use HandlesEventOnce;

    public function handle(PlanChangeRequested $event): void
    {
        $this->once($event, function () use ($event): void {
            $request = PlanChangeRequest::query()->with(['toPlan', 'fromPlan', 'user'])->find($event->requestId);

            if ($request === null || $request->user === null) {
                return;
            }

            $request->user->notify(new PlanRequestReceivedNotification($request));
            Notification::route('mail', config('mail.from.address'))->notify(new PlanRequestStaffNotification($request));
        });
    }
}
