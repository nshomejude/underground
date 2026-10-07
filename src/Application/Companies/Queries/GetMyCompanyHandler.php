<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;

final class GetMyCompanyHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly GetCompanyAsManagerHandler $details,
    ) {}

    public function __invoke(GetMyCompany $query): ?CompanyDetails
    {
        $companyId = $this->access->companyIdFor($query->userId);

        return $companyId === null ? null : ($this->details)(new GetCompanyAsManager($companyId, $query->userId));
    }
}
