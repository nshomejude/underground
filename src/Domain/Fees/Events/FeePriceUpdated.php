<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** fees.price.updated.v1 (audit): fee_code, scope, from_minor, to_minor, currency, actor_id. */
final class FeePriceUpdated extends BaseDomainEvent
{
    public function type(): string
    {
        return 'fees.price.updated.v1';
    }

    public function aggregateType(): string
    {
        return 'fee';
    }
}
