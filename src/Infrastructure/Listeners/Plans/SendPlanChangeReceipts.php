<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Plans;

use App\Models\PlanChangeRequest;
use App\Notifications\PlanRequestReceivedNotification;
use App\Notifications\PlanRequestStaffNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/** plans.plan_change.requested.v1: email the member a receipt and tell staff. */
final class SendPlanChangeReceipts implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function handle(OutboxEventPublished $published): void
    {
        if ($published->event->type() !== 'plans.plan_change.requested.v1') {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $request = PlanChangeRequest::query()->with(['toPlan', 'fromPlan', 'user'])->find($event->payload()['request_id'] ?? 0);

            if ($request === null || $request->user === null) {
                return;
            }

            $request->user->notify(new PlanRequestReceivedNotification($request));
            Notification::route('mail', config('mail.from.address'))->notify(new PlanRequestStaffNotification($request));
        });
    }
}
