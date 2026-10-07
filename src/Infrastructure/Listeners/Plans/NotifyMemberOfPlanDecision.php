<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Plans;

use App\Models\PlanChangeRequest;
use App\Notifications\PlanRequestDecidedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/** plans.plan_change.decided.v1: email the member the outcome. */
final class NotifyMemberOfPlanDecision implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function handle(OutboxEventPublished $published): void
    {
        if ($published->event->type() !== 'plans.plan_change.decided.v1') {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $request = PlanChangeRequest::query()->with(['toPlan', 'fromPlan', 'user'])->find($event->payload()['request_id'] ?? 0);

            $request?->user?->notify(new PlanRequestDecidedNotification($request));
        });
    }
}
