<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Infrastructure\Projects\Models\ProjectContribution;

final class FailContributionHandler
{
    public function __invoke(FailContribution $c): void
    {
        ProjectContribution::query()->where('intent_id', $c->intentId)->where('status', 'pending')
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
