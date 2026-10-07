<?php

declare(strict_types=1);

namespace Infrastructure\Companies;

use Domain\Shared\Contracts\CurrentCompany;
use Illuminate\Support\Facades\DB;

/** The company a user acts for, from company_members (a user acts for at most one company). */
final class MembershipCurrentCompany implements CurrentCompany
{
    public function idFor(int $userId): ?int
    {
        $id = DB::table('company_members')
            ->join('companies', 'companies.id', '=', 'company_members.company_id')
            ->where('company_members.user_id', $userId)
            ->whereNull('companies.deleted_at')
            ->value('company_members.company_id');

        return $id === null ? null : (int) $id;
    }
}
