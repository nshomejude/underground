<?php

declare(strict_types=1);

namespace Tests\Feature\Investment;

use App\Models\User;
use Application\Companies\Commands\AddCompanyMember;
use Application\Investment\Commands\DeleteFinancialReport;
use Application\Investment\Commands\ReviewFinancialReport;
use Application\Investment\Commands\SaveFinancialReport;
use Application\Investment\Commands\SaveOpportunity;
use Application\Investment\Commands\SubmitFinancialReport;
use Application\Investment\Queries\CompanyGrowth;
use Application\Investment\Queries\GetOpportunity;
use Application\Investment\Queries\ListMyFinancials;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Investment\Models\FinancialReport;
use Infrastructure\Investment\Notifications\FinancialReportDue;
use Shared\Bus\QueryBus;

final class FinancialsCommandsTest extends InvestmentTestCase
{
    private function ask(object $query): mixed
    {
        return $this->app->make(QueryBus::class)->ask($query);
    }

    private function assertViolation(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());
        }
    }

    private function submit(User $owner, int $year, int $revenue, int $profit = 1000, int $employees = 10): void
    {
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, $year, ['revenue_minor' => $revenue, 'net_profit_minor' => $profit, 'employees' => $employees]));
        $this->bus()->dispatch(new SubmitFinancialReport($owner->id, $year));
    }

    public function test_draft_submit_correction_keeps_revision_history_and_emits_the_event(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $year = (int) now()->year - 1;

        $this->bus()->dispatch(new SaveFinancialReport($owner->id, $year, ['revenue_minor' => 100_000_000, 'net_profit_minor' => 9_000_000]));
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, $year, ['revenue_minor' => 120_000_000]));
        $this->assertSame(1, FinancialReport::query()->count(), 'one report per company per year');
        $this->assertDatabaseHas('company_financial_reports', ['company_id' => $company->id, 'fiscal_year' => $year, 'revenue_minor' => 120_000_000, 'revision' => 1, 'status' => 'draft']);

        $this->bus()->dispatch(new SubmitFinancialReport($owner->id, $year));
        $payload = $this->recordedEvents('companies.financials.submitted.v1')[0]['payload'];
        $this->assertSame(['company_id' => $company->id, 'member_id' => $owner->id, 'fiscal_year' => $year, 'revenue_minor' => 120_000_000, 'net_profit_minor' => 9_000_000, 'currency' => 'XAF'], array_diff_key($payload, ['revision' => 1]));

        $this->assertViolation(409, fn () => $this->bus()->dispatch(new SubmitFinancialReport($owner->id, $year)));
        $this->assertViolation(409, fn () => $this->bus()->dispatch(new DeleteFinancialReport($owner->id, $year)));

        // Correction after submission archives revision 1 and returns to draft as revision 2.
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, $year, ['revenue_minor' => 125_000_000]));
        $report = FinancialReport::query()->firstOrFail();
        $this->assertSame(['draft', 2], [$report->status, $report->revision]);
        $this->assertDatabaseHas('company_financial_revisions', ['report_id' => $report->id, 'revision' => 1, 'status' => 'submitted']);
        $this->bus()->dispatch(new SubmitFinancialReport($owner->id, $year));
        $this->assertCount(2, $this->recordedEvents('companies.financials.submitted.v1'));

        $mine = $this->ask(new ListMyFinancials($owner->id));
        $this->assertSame(120_000_000, $mine['reports'][0]['revisions'][0]['figures']['revenue_minor']);
    }

    public function test_year_rules_and_drafts_can_be_deleted(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);

        $this->assertViolation(422, fn () => $this->bus()->dispatch(new SaveFinancialReport($owner->id, (int) now()->year + 1, ['revenue_minor' => 1])));
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, 2023, ['employees' => 4]));
        $this->assertViolation(422, fn () => $this->bus()->dispatch(new SubmitFinancialReport($owner->id, 2023)));
        $this->bus()->dispatch(new DeleteFinancialReport($owner->id, 2023));
        $this->assertSame(0, FinancialReport::query()->count());
    }

    public function test_financials_are_private_to_the_company_and_staff(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $this->submit($owner, 2024, 50_000_000);

        $staff = $this->voter('Staff');
        $this->bus()->dispatch(new AddCompanyMember($company->id, $owner->id, $staff->email, 'staff'));
        // Statements and their revisions are for the company's owner/admin only, not its staff (M5).
        $this->assertViolation(403, fn () => $this->ask(new ListMyFinancials($staff->id)));
        $this->assertViolation(403, fn () => $this->bus()->dispatch(new SaveFinancialReport($staff->id, 2024, ['revenue_minor' => 1])));
        $this->assertSame(50_000_000, $this->ask(new ListMyFinancials($owner->id))['reports'][0]['revenue_minor']);

        $outsider = $this->voter('Outsider');
        $this->assertViolation(404, fn () => $this->ask(new ListMyFinancials($outsider->id)));

        // Not shown on an investment profile unless the company opts in.
        $investor = $this->investor();
        $id = $this->roundFor($owner);
        $this->assertNull($this->ask(new GetOpportunity($id, $investor->id))['financials']);
        $this->bus()->dispatch(new SaveOpportunity($owner->id, ['share_financials' => true], $id));
        $this->assertSame(50_000_000, $this->ask(new GetOpportunity($id, $investor->id))['financials'][0]['revenue_minor']);
    }

    public function test_admin_acknowledges_or_queries_with_audit(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $this->submit($owner, 2024, 10);
        $report = FinancialReport::query()->firstOrFail();

        $this->assertViolation(403, fn () => $this->bus()->dispatch(new ReviewFinancialReport($report->id, $owner->id, true)));
        $admin = $this->admin();
        $admin->forceFill(['is_finance' => true])->save();
        $this->assertViolation(422, fn () => $this->bus()->dispatch(new ReviewFinancialReport($report->id, $admin->id, false, '')));

        $this->bus()->dispatch(new ReviewFinancialReport($report->id, $admin->id, false, 'Revenue looks off by 1000x'));
        $this->assertDatabaseHas('company_financial_reports', ['id' => $report->id, 'status' => 'queried', 'review_note' => 'Revenue looks off by 1000x']);
        $this->assertDatabaseHas('investment_activity', ['action' => 'financials.queried', 'subject_id' => $report->id, 'actor_id' => $admin->id]);
        $this->assertCount(1, $this->recordedEvents('companies.financials.reviewed.v1'));
        $this->assertTrue(DB::table('audit_logs')->where('command', ReviewFinancialReport::class)->where('outcome', 'succeeded')->exists());

        // The company corrects and resubmits; staff acknowledge.
        $this->submit($owner, 2024, 10_000);
        $this->bus()->dispatch(new ReviewFinancialReport($report->id, $admin->id, true));
        $this->assertDatabaseHas('company_financial_reports', ['id' => $report->id, 'status' => 'acknowledged', 'revision' => 2]);
    }

    public function test_financials_review_and_admin_list_require_the_finance_gate_not_just_admin(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $this->submit($owner, 2024, 10);
        $report = FinancialReport::query()->firstOrFail();

        $plainAdmin = $this->admin();
        $this->assertViolation(403, fn () => $this->bus()->dispatch(new ReviewFinancialReport($report->id, $plainAdmin->id, true)));
        $this->assertViolation(403, fn () => $this->ask(new \Application\Investment\Queries\AdminListFinancials($plainAdmin->id)));

        $finance = $this->admin();
        $finance->forceFill(['is_finance' => true])->save();
        $this->assertCount(1, $this->ask(new \Application\Investment\Queries\AdminListFinancials($finance->id)));
    }

    public function test_growth_trend_and_aggregates_with_small_bucket_suppression(): void
    {
        $owners = [];
        foreach (range(1, 6) as $i) {
            $owners[$i] = $this->voter("Owner {$i}");
            $this->companyFor($owners[$i], ['legal_name' => "Agro {$i} SARL", 'region' => 'littoral', 'size_band' => 'small'], $i <= 5 ? ['agriculture'] : ['energy']);
            $this->submit($owners[$i], 2023, 1000 * $i);
            $this->submit($owners[$i], 2024, 1500 * $i);
        }
        $this->submit($owners[1], 2025, 3000);

        $mine = $this->ask(new ListMyFinancials($owners[1]->id));
        $this->assertSame(50.0, $mine['trend']['series'][2024]['yoy']);
        $this->assertSame(100.0, $mine['trend']['series'][2025]['yoy']);
        $this->assertSame(73.2, $mine['trend']['cagr']);

        $investor = $this->investor();
        config(['investment.growth.rounding_minor' => 100]);
        $this->artisan('investment:snapshot-growth')->assertSuccessful();
        $bySector = $this->ask(new CompanyGrowth($investor->id, 'sector', 2024));
        $agri = collect($bySector['data'])->firstWhere('bucket', 'agriculture');
        $energy = collect($bySector['data'])->firstWhere('bucket', 'energy');
        $this->assertSame(5, $agri['companies']);
        $this->assertSame(1500 * 15, $agri['revenue_total_minor']);
        $this->assertSame(50.0, $agri['revenue_growth_pct']);
        $this->assertSame(50.0, $agri['revenue_growth_median_pct']);
        $this->assertTrue($energy['suppressed']);
        $this->assertArrayNotHasKey('revenue_total_minor', $energy);

        // Partners cannot lift suppression or see individual companies; staff can.
        $this->assertTrue(collect($this->ask(new CompanyGrowth($investor->id, 'sector', 2024, suppress: false))['data'])->firstWhere('bucket', 'energy')['suppressed']);
        $this->assertViolation(403, fn () => $this->ask(new CompanyGrowth($investor->id, 'company')));
        $this->assertViolation(403, fn () => $this->ask(new CompanyGrowth($owners[1]->id, 'sector')));

        $admin = $this->admin();
        $this->assertSame(1, collect($this->ask(new CompanyGrowth($admin->id, 'sector', 2024, suppress: false))['data'])->firstWhere('bucket', 'energy')['companies']);
        $perCompany = collect($this->ask(new CompanyGrowth($admin->id, 'company'))['data'])->firstWhere('name', 'Agro 1 SARL');
        $this->assertSame(73.2, $perCompany['cagr_pct']);
    }

    public function test_partner_growth_aggregates_resist_differencing(): void
    {
        config(['investment.growth.rounding_minor' => 1_000_000, 'investment.growth.dominance_pct' => 50]);
        $owners = [];
        foreach (range(1, 6) as $i) {
            $owners[$i] = $this->voter("Owner {$i}");
            $this->companyFor($owners[$i], ['legal_name' => "Co {$i} SARL", 'region' => 'littoral', 'size_band' => $i <= 5 ? 'small' : 'medium'], $i <= 5 ? ['agriculture'] : ['energy']);
        }
        // Agriculture: five comparable companies. Region "littoral" also holds a giant (energy, medium).
        foreach (range(1, 5) as $i) {
            $this->submit($owners[$i], 2024, 10_400_000 + $i * 100_000, 1_234_567);
        }
        $this->submit($owners[6], 2024, 900_000_000, 50_000_000);
        $this->artisan('investment:snapshot-growth')->assertSuccessful();

        $investor = $this->investor();
        $agri = collect($this->ask(new CompanyGrowth($investor->id, 'sector', 2024))['data'])->firstWhere('bucket', 'agriculture');
        // Totals are rounded to the configured unit: one company's exact figure cannot be read off.
        $this->assertSame(54_000_000, $agri['revenue_total_minor']);
        $this->assertSame(0, $agri['revenue_total_minor'] % 1_000_000);
        $this->assertSame(0, $agri['net_profit_total_minor'] % 1_000_000);
        $this->assertSame(0, $agri['revenue_median_minor'] % 1_000_000);

        // Dominance: one company is > 50 % of the littoral bucket, so it is suppressed for partners.
        $littoral = collect($this->ask(new CompanyGrowth($investor->id, 'region', 2024))['data'])->firstWhere('bucket', 'littoral');
        $this->assertTrue($littoral['suppressed']);
        $this->assertArrayNotHasKey('revenue_total_minor', $littoral);

        // Served from the snapshot, not live: a new submission is invisible to partners until the next run.
        $late = $this->voter('Late');
        $this->companyFor($late, ['legal_name' => 'Late SARL', 'region' => 'centre', 'size_band' => 'small'], ['agriculture']);
        $this->submit($late, 2024, 11_000_000);
        $this->assertSame(5, collect($this->ask(new CompanyGrowth($investor->id, 'sector', 2024))['data'])->firstWhere('bucket', 'agriculture')['companies']);
        $this->assertNotNull($this->ask(new CompanyGrowth($investor->id, 'sector', 2024))['meta']['snapshot_at']);

        // Staff keep the live, exact view.
        $this->assertSame(6, collect($this->ask(new CompanyGrowth($this->admin()->id, 'sector', 2024, suppress: false))['data'])->firstWhere('bucket', 'agriculture')['companies']);

        $this->artisan('investment:snapshot-growth')->assertSuccessful();
        $this->assertSame(6, collect($this->ask(new CompanyGrowth($investor->id, 'sector', 2024))['data'])->firstWhere('bucket', 'agriculture')['companies']);
    }

    public function test_the_growth_snapshot_is_scheduled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())->map(fn ($e) => (string) $e->command);
        $this->assertTrue($events->contains(fn (string $c) => str_contains($c, 'investment:snapshot-growth')));
    }

    public function test_yearly_reminders_are_queued_for_companies_without_a_submission(): void
    {
        Notification::fake();
        $late = $this->voter('Late');
        $this->companyFor($late, ['legal_name' => 'Late SARL']);
        $done = $this->voter('Done');
        $this->companyFor($done, ['legal_name' => 'Done SARL']);
        $this->submit($done, (int) now()->year - 1, 10);

        $this->artisan('financials:remind')->assertSuccessful();
        $this->artisan('financials:remind')->assertSuccessful(); // re-run is a no-op within a week

        Notification::assertSentToTimes($late, FinancialReportDue::class, 1);
        Notification::assertNotSentTo($done, FinancialReportDue::class);
        $this->assertContains(ShouldQueue::class, class_implements(FinancialReportDue::class));

        $events = collect($this->app->make(Schedule::class)->events())->map(fn ($e) => $e->command);
        $this->assertTrue($events->contains(fn ($c) => str_contains((string) $c, 'financials:remind')));
    }
}
