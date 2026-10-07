<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

/**
 * PUBLIC QUERY for other contexts (the Network directory): for a batch of user ids, the listed
 * (active) company each acts for, as a small card. Users without a listed company are absent, so
 * the directory keeps rendering for them unchanged. One query for the whole batch.
 *
 * Handler returns array<int userId, array{company_id: int, slug: string, name: string, role: string,
 * region: ?string, region_name: ?string, sector_slugs: list<string>, logo_url: ?string}>.
 */
final readonly class CompanyCardsForMembers
{
    /** @param list<int> $userIds */
    public function __construct(public array $userIds) {}
}
