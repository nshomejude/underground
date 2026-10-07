<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final class GetSettlementProofHandler
{
    public function __construct(private readonly RevenueShareAccess $access) {}

    /** @return array{path: string, name: string} */
    public function __invoke(GetSettlementProof $query): array
    {
        $viewer = $this->access->viewer($query->actorId);
        $s = DB::table('revenue_settlements')->where('id', $query->settlementId)->first();

        if ($s === null || $s->proof_path === null || ($viewer['beneficiary_id'] !== null && (int) $s->beneficiary_id !== $viewer['beneficiary_id'])) {
            throw RuleViolation::notFound('No such proof.');
        }

        return ['path' => (string) $s->proof_path, 'name' => (string) ($s->proof_name ?: basename((string) $s->proof_path))];
    }
}
