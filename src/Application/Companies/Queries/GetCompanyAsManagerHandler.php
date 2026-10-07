<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;
use Infrastructure\Companies\Models\CompanyMember;

final class GetCompanyAsManagerHandler
{
    public function __construct(private readonly CompanyAccess $access) {}

    public function __invoke(GetCompanyAsManager $query): CompanyDetails
    {
        $company = $this->access->view($query->companyId, $query->viewerId);
        $role = $this->access->roleOf($company->id, $query->viewerId);

        return new CompanyDetails(
            company: $company,
            role: $role,
            canManage: $this->access->isAdmin($query->viewerId) || $role?->canManageProfile() === true,
            canManageMembers: $this->access->isAdmin($query->viewerId) || $role?->canManageMembers() === true,
            offerings: $company->offerings()->get()->all(),
            people: $company->people()->get()->all(),
            branches: $company->branches()->get()->all(),
            documents: $company->documents()->get()->all(),
            members: CompanyMember::query()->with('user:id,name,email')->where('company_id', $company->id)->orderBy('id')->get()->all(),
        );
    }
}
