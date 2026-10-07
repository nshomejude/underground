<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Domain\Companies\ValueObjects\CompanyRole;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyBranch;
use Infrastructure\Companies\Models\CompanyDocument;
use Infrastructure\Companies\Models\CompanyMember;
use Infrastructure\Companies\Models\CompanyOffering;
use Infrastructure\Companies\Models\CompanyPerson;

/** Read model for the company's own pages and the admin detail page. */
final readonly class CompanyDetails
{
    /**
     * @param  list<CompanyOffering>  $offerings
     * @param  list<CompanyPerson>  $people
     * @param  list<CompanyBranch>  $branches
     * @param  list<CompanyDocument>  $documents
     * @param  list<CompanyMember>  $members
     */
    public function __construct(
        public Company $company,
        public ?CompanyRole $role,
        public bool $canManage,
        public bool $canManageMembers,
        public array $offerings,
        public array $people,
        public array $branches,
        public array $documents,
        public array $members,
    ) {}
}
