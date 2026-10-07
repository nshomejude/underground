<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

/**
 * One company by id or slug as other members see it. Unlisted companies (not active) are 404
 * unless the viewer acts for that company or is a staff admin.
 */
final readonly class GetListedCompany
{
    public function __construct(public string $idOrSlug, public int $viewerId) {}
}
