<?php

declare(strict_types=1);

namespace Domain\Plans\Events;

use Shared\Events\BaseDomainEvent;

/** plans.subscription.activated.v1: subscription_id, member_id, plan_id, period_start, period_end, amount_minor, currency, intent_id. */
final class PlanSubscriptionActivated extends BaseDomainEvent
{
    public function type(): string
    {
        return 'plans.subscription.activated.v1';
    }

    public function aggregateType(): string
    {
        return 'plan_subscription';
    }
}
