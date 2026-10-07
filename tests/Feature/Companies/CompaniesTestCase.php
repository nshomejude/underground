<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\User;
use Application\Companies\Commands\RegisterCompany;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;
use Shared\Bus\CommandBus;
use Tests\Feature\Governance\GovernanceTestCase;

abstract class CompaniesTestCase extends GovernanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agriculture' => 'Agriculture', 'energy' => 'Energy', 'ict' => 'ICT & Digital'] as $slug => $name) {
            DB::table('sectors')->insert(['slug' => $slug, 'name' => $name, 'summary' => 's', 'motif' => 'm', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @param array<string, mixed> $profile */
    protected function companyFor(User $owner, array $profile = [], array $sectors = ['agriculture']): Company
    {
        $id = $this->app->make(CommandBus::class)->dispatch(new RegisterCompany($owner->id, $profile + [
            'legal_name' => 'Acme Cameroun SARL', 'region' => 'littoral', 'city' => 'Douala',
        ], $sectors));

        return Company::query()->findOrFail($id);
    }

    protected function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }
}
