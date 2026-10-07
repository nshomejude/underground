<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/**
 * Allocation ledger (finance only), newest first, cursor-paginated.
 * Filters: from, to, purpose, channel, beneficiary, intent_id, kind, unmapped.
 */
final readonly class ListAllocations
{
    /** @param array<string, mixed> $filters */
    public function __construct(public int $actorId, public array $filters = [], public ?string $cursor = null, public ?int $limit = null) {}
}
