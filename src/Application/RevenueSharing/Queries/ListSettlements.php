<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/** Settlements (payouts), newest first. Finance: all (filter beneficiary); operator: its own only. */
final readonly class ListSettlements
{
    /** @param array<string, mixed> $filters from, to, beneficiary */
    public function __construct(public int $actorId, public array $filters = [], public ?string $cursor = null, public ?int $limit = null) {}
}
