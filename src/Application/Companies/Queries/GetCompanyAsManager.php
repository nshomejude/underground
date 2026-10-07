<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

/** The full company record for one of its users or a staff admin (404 for anyone else). */
final readonly class GetCompanyAsManager
{
    public function __construct(public int $companyId, public int $viewerId) {}
}
