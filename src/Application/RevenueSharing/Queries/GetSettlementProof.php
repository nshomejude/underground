<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/** The stored proof of a settlement ({path, name}); 404 when absent or not visible to the caller. */
final readonly class GetSettlementProof
{
    public function __construct(public int $actorId, public int $settlementId) {}
}
