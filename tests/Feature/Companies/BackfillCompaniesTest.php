<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\CompanyVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;

final class BackfillCompaniesTest extends CompaniesTestCase
{
    public function test_backfill_creates_one_company_per_verified_or_approved_member_and_is_idempotent(): void
    {
        $verified = User::factory()->create(['name' => 'Verified']);
        CompanyVerification::factory()->create([
            'user_id' => $verified->id, 'status' => 'approved', 'company_name' => 'Verified Co SARL', 'trading_name' => 'VerCo',
            'registration_number' => 'RC/DLA/2020/B/123', 'tax_id_last4' => '345A', 'incorporation_date' => '2015-04-01',
            'sectors' => ['Agriculture', 'Space mining'],
        ]);
        $member = $this->member('Approved Member'); // approved application with organisation "Org"
        DB::table('member_profiles')->updateOrInsert(['user_id' => $member->id], ['sectors' => json_encode(['energy']), 'city' => 'Bafoussam', 'organisation_name' => null, 'created_at' => now(), 'updated_at' => now()]);
        $pending = User::factory()->create();
        CompanyVerification::factory()->create(['user_id' => $pending->id, 'status' => 'submitted', 'company_name' => 'Pending Co']);
        $existing = $this->voter('Existing');
        $this->companyFor($existing, ['legal_name' => 'Already There']);
        $this->captureOutbox();

        $this->artisan('companies:backfill')->assertSuccessful();

        $this->assertSame(3, Company::query()->count());
        $co = Company::query()->where('legal_name', 'Verified Co SARL')->firstOrFail();
        $this->assertSame('VerCo', $co->trade_name);
        $this->assertSame(2015, $co->founded_year);
        $this->assertSame(['Space mining'], $co->legacy_sectors);
        $this->assertSame(['agriculture'], array_column($co->sectorList(), 'slug'));
        $this->assertNotNull($co->source_verification_id);
        $org = Company::query()->where('legal_name', 'Org')->firstOrFail();
        $this->assertSame('Bafoussam', $org->city);
        $this->assertSame(['energy'], array_column($org->sectorList(), 'slug'));
        $this->assertCount(2, $this->recordedEvents('companies.company.registered.v1'));
        $this->assertSame(0, Company::query()->where('legal_name', 'Pending Co')->count());

        $this->artisan('companies:backfill')->assertSuccessful();
        $this->assertSame(3, Company::query()->count());
        $this->assertCount(2, $this->recordedEvents('companies.company.registered.v1'));
    }
}
