<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\Company;

final class GetListedCompanyHandler
{
    public function __construct(private readonly CompanyAccess $access) {}

    public function __invoke(GetListedCompany $query): Company
    {
        $company = ctype_digit($query->idOrSlug)
            ? Company::query()->whereKey((int) $query->idOrSlug)->first()
            : Company::query()->where('slug', $query->idOrSlug)->first();

        if ($company === null) {
            throw RuleViolation::notFound('Company not found.');
        }

        if (! $company->statusEnum()->isListed()
            && $this->access->roleOf($company->id, $query->viewerId) === null
            && ! $this->access->isAdmin($query->viewerId)) {
            throw RuleViolation::notFound('Company not found.');
        }

        return $company;
    }
}
