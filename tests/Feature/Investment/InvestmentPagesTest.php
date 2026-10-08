<?php

declare(strict_types=1);

namespace Tests\Feature\Investment;

use Application\Investment\Commands\SaveFinancialReport;
use Application\Investment\Commands\SubmitFinancialReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Investment\Models\FinancialReport;
use Infrastructure\Investment\Models\InvestmentInterest;
use Infrastructure\Investment\Models\InvestmentOpportunity;

final class InvestmentPagesTest extends InvestmentTestCase
{
    public function test_company_creates_publishes_and_manages_a_round_on_the_web(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $this->companyFor($owner);

        $this->actingAs($owner)->get('/account/company/investment')->assertOk()->assertSee('New funding round');

        $this->actingAs($owner)->post('/account/company/investment', [
            'title' => 'Web round', 'amount_sought_minor' => '20000000', 'instrument' => 'debt',
            'use_of_funds_text' => "Trucks | 15 000 000\nStock | 5000000",
            'milestones_text' => 'Opened Garoua depot | 2024-06-01',
            'awards_text' => 'Prix PME 2023',
            'team_text' => 'Marie N. | CFO',
        ])->assertRedirect();

        $round = InvestmentOpportunity::query()->firstOrFail();
        $this->assertSame([['label' => 'Trucks', 'amount_minor' => 15_000_000], ['label' => 'Stock', 'amount_minor' => 5_000_000]], $round->use_of_funds);
        $this->assertSame('Prix PME 2023', $round->traction['awards'][0]);

        $this->actingAs($owner)->get("/account/company/investment/{$round->id}")->assertOk()->assertSee('Trucks | 15000000');
        $this->actingAs($owner)->post("/account/company/investment/{$round->id}/documents", ['kind' => 'business_plan', 'file' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%%EOF")])->assertRedirect();
        $docId = $round->documents()->value('id');
        $this->assertFalse((bool) $round->documents()->value('staff_visible'), 'data-room documents are hidden from company staff by default');
        $this->actingAs($owner)->get("/account/company/investment/{$round->id}")->assertOk()->assertSee('Share with company staff');
        $this->actingAs($owner)->post("/account/company/investment/documents/{$docId}/staff-visibility", ['staff_visible' => '1'])->assertRedirect();
        $this->assertTrue((bool) $round->documents()->value('staff_visible'));
        $this->actingAs($owner)->post("/account/company/investment/{$round->id}/publish")->assertRedirect();
        $this->assertSame('published', $round->fresh()->status);

        // Outsiders cannot reach the management page.
        $this->actingAs($this->voter('Outsider'))->get("/account/company/investment/{$round->id}")->assertNotFound();

        // Investor flow on /investments.
        $investor = $this->investor();
        $this->actingAs($investor)->get('/investments?instrument=debt')->assertOk()->assertSee('Web round');
        $this->actingAs($investor)->get("/investments/{$round->id}")->assertOk()->assertSee('1 private document(s)', false)->assertSee('Opened Garoua depot');
        $this->actingAs($investor)->post("/investments/{$round->id}/interest", ['request_documents' => '1', 'message' => 'Hello'])->assertRedirect();
        $docId = $round->documents()->value('id');
        $this->actingAs($investor)->get("/investments/{$round->id}/documents/{$docId}")->assertNotFound();

        $interest = InvestmentInterest::query()->firstOrFail();
        $this->actingAs($owner)->get("/account/company/investment/{$round->id}")->assertSee('Grant access');
        $this->actingAs($owner)->post("/account/company/investment/interests/{$interest->id}/decision", ['grant' => '1'])->assertRedirect();
        $this->actingAs($investor)->get("/investments/{$round->id}/documents/{$docId}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('investment_activity', ['action' => 'document.downloaded', 'actor_id' => $investor->id]);
    }

    public function test_non_investor_sees_the_application_form_and_no_listing(): void
    {
        $this->roundFor($this->voter('Owner'));
        $user = $this->voter('Curious');

        $this->actingAs($user)->get('/investments')->assertOk()->assertSee('Verified investor status')->assertDontSee('Expand cassava processing');
        $this->actingAs($user)->post('/investments/apply', ['kind' => 'individual', 'organisation' => 'Angel'])->assertRedirect();
        $this->assertDatabaseHas('investor_profiles', ['user_id' => $user->id, 'status' => 'pending']);
        $this->app['auth']->forgetGuards();
        $this->get('/investments')->assertRedirect();
    }

    public function test_company_financials_page_with_trend_chart(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, 2023, ['revenue_minor' => 1000]));
        $this->bus()->dispatch(new SubmitFinancialReport($owner->id, 2023));

        $this->actingAs($owner)->post('/account/company/financials', ['fiscal_year' => 2024, 'revenue_minor' => 1500, 'employees' => 3])->assertRedirect();
        $this->actingAs($owner)->post('/account/company/financials/2024/submit')->assertRedirect();

        $this->actingAs($owner)->get('/account/company/financials')->assertOk()
            ->assertSee('<svg', false)->assertSee('50%')->assertSee('Compound annual growth');

        $this->actingAs($owner)->post('/account/company/financials', ['fiscal_year' => (int) now()->year + 1, 'revenue_minor' => 1])->assertSessionHasErrors('fiscal_year');
        $this->actingAs($this->voter('No company'))->get('/account/company/financials')->assertOk()->assertSee('Register your company first');
    }

    public function test_admin_pages_moderation_investor_approval_review_and_csv(): void
    {
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner);
        $this->bus()->dispatch(new SaveFinancialReport($owner->id, 2024, ['revenue_minor' => 5000, 'net_profit_minor' => -10]));
        $this->bus()->dispatch(new SubmitFinancialReport($owner->id, 2024));
        $applicant = $this->investor('Applicant', 'pending');
        $admin = $this->admin();
        $admin->forceFill(['is_finance' => true])->save(); // /admin/financials needs the finance gate

        $this->actingAs($owner)->get('/admin/investments')->assertForbidden();
        $this->actingAs($owner)->get('/admin/financials')->assertForbidden();

        $this->actingAs($admin)->get('/admin/investments')->assertOk()->assertSee('Applicant Capital')->assertSee('Expand cassava processing');
        $this->actingAs($admin)->post("/admin/investments/investors/{$applicant->id}/review", ['approve' => '1'])->assertRedirect();
        $this->assertDatabaseHas('investor_profiles', ['user_id' => $applicant->id, 'status' => 'approved']);
        $this->actingAs($admin)->post("/admin/investments/{$id}/moderate", ['hidden' => '1', 'note' => 'Check claims'])->assertRedirect();
        $this->assertTrue(InvestmentOpportunity::query()->findOrFail($id)->is_hidden);

        $this->actingAs($admin)->get('/admin/financials')->assertOk()->assertSee('Acme Cameroun SARL')->assertSee('<svg', false);
        $this->actingAs($admin)->get('/admin/financials?group_by=company')->assertOk()->assertSee('CAGR');

        $report = FinancialReport::query()->firstOrFail();
        $this->actingAs($admin)->post("/admin/financials/{$report->id}/review", ['acknowledge' => '0', 'note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post("/admin/financials/{$report->id}/review", ['acknowledge' => '1'])->assertRedirect();
        $this->assertSame('acknowledged', $report->fresh()->status);

        $csv = $this->actingAs($admin)->get('/admin/financials/export?year=2024')->assertOk()->streamedContent();
        $this->assertStringContainsString('company_name', $csv);
        $this->assertStringContainsString('"Acme Cameroun SARL",', $csv);
        $this->assertStringContainsString(',-10,', $csv);
    }
}
