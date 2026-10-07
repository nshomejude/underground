<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

/**
 * A company's offerings, people or branches as the viewer may see them. Outsiders see published
 * offerings and public people (name, role, title only); the company's users and staff admins see all.
 */
final readonly class ListCompanyRecords
{
    public function __construct(public string $kind, public string $idOrSlug, public int $viewerId) {}
}
