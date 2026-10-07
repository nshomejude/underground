<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Support\ViewerStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;

final class GetDealHandler
{
    public function __construct(private readonly ViewerStatus $viewers) {}

    public function __invoke(GetDeal $query): DealRecord
    {
        $this->viewers->requireNetworkAccess($query->viewerId);

        return DealRecord::query()->with(['owner.profile', 'counterparty.profile', 'changes'])
            ->whereKey($query->dealId)->involving($query->viewerId)->first()
            ?? throw RuleViolation::notFound('Deal not found.');
    }
}
