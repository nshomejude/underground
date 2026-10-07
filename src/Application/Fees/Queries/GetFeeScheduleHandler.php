<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use Application\Fees\Support\FeeSchedule;

final class GetFeeScheduleHandler
{
    public function __construct(private readonly FeeSchedule $fees) {}

    /** @return list<array<string, mixed>> */
    public function __invoke(GetFeeSchedule $query): array
    {
        return $this->fees->tiers($query->year);
    }
}
