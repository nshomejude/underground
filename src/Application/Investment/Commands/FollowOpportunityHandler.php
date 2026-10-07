<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Illuminate\Support\Facades\DB;

final class FollowOpportunityHandler
{
    public function __construct(private readonly InvestmentAccess $access) {}

    public function __invoke(FollowOpportunity $command): void
    {
        $opportunity = $this->access->view($command->opportunityId, $command->userId);
        $where = ['opportunity_id' => $opportunity->id, 'user_id' => $command->userId];

        if (! $command->follow) {
            DB::table('investment_follows')->where($where)->delete();

            return;
        }

        DB::table('investment_follows')->insertOrIgnore($where + ['created_at' => now()]);
    }
}
