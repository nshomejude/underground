<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Application\RevenueSharing\Services\RevenueShareReports;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final class GetBeneficiaryStatementHandler
{
    public function __construct(private readonly RevenueShareAccess $access, private readonly RevenueShareReports $reports) {}

    /** @return array<string, mixed> */
    public function __invoke(GetBeneficiaryStatement $query): array
    {
        $viewer = $this->access->viewer($query->actorId);
        $id = DB::table('revenue_beneficiaries')->where('code', $query->beneficiary)->value('id');

        if ($id === null || ($viewer['beneficiary_id'] !== null && (int) $id !== $viewer['beneficiary_id'])) {
            throw RuleViolation::notFound('No such beneficiary.');
        }
        [$from, $to] = Period::of($query->from, $query->to);

        return $this->reports->statement($query->beneficiary, $from, $to);
    }
}
