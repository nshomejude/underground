<?php

declare(strict_types=1);

namespace Tests\Feature\Investment;

use App\Models\User;
use Application\Investment\Commands\ChangeOpportunityStatus;
use Application\Investment\Commands\SaveOpportunity;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\InvestorProfile;
use Tests\Feature\Companies\CompaniesTestCase;

abstract class InvestmentTestCase extends CompaniesTestCase
{
    protected function investor(string $name = 'Investor', string $status = 'approved'): User
    {
        // An approved member (API keys require one) without a company, flagged as investor.
        $user = $this->voter($name);
        InvestorProfile::query()->create(['user_id' => $user->id, 'kind' => 'fund', 'organisation' => $name.' Capital', 'status' => $status]);

        return $user;
    }

    /** A staff admin who is also an approved member, so they can hold an API key. */
    protected function staffMember(): User
    {
        $user = $this->voter('Staff Admin');
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    /** @return array<string, mixed> */
    protected function roundData(array $over = []): array
    {
        return $over + [
            'title' => 'Expand cassava processing',
            'summary' => 'A second line in Douala',
            'amount_sought_minor' => 50_000_000,
            'min_ticket_minor' => 5_000_000,
            'instrument' => 'equity',
            'stage' => 'growth',
            'use_of_funds' => [['label' => 'Machinery', 'amount_minor' => 30_000_000], ['label' => 'Working capital', 'amount_minor' => 20_000_000]],
            'traction' => ['revenue_band' => '50m_250m', 'employees' => 24, 'milestones' => [['title' => 'ISO 22000', 'date' => '2025-03-01']], 'awards' => ['Best SME 2024']],
            'team' => [['name' => 'A. Fouda', 'role' => 'CEO']],
        ];
    }

    /** Registers a company for $owner and creates (and by default publishes) a round. */
    protected function roundFor(User $owner, array $over = [], bool $publish = true, array $profile = [], array $sectors = ['agriculture']): int
    {
        if (DB::table('company_members')->where('user_id', $owner->id)->doesntExist()) {
            $this->companyFor($owner, $profile, $sectors);
        }

        $id = $this->bus()->dispatch(new SaveOpportunity($owner->id, $this->roundData($over)));

        if ($publish) {
            $this->bus()->dispatch(new ChangeOpportunityStatus($id, $owner->id, 'published'));
        }

        return $id;
    }

    protected function block(User $a, User $b): void
    {
        DB::table('connections')->insert(['requester_id' => $a->id, 'addressee_id' => $b->id, 'status' => 'blocked', 'blocked_by' => $a->id, 'created_at' => now(), 'updated_at' => now()]);
    }
}
