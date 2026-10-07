<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancePagesTest extends TestCase
{
    use AccountingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
    }

    public function test_guests_and_non_admins_are_kept_out(): void
    {
        $this->get('/admin/finance')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/admin/finance')->assertForbidden();
    }

    public function test_every_page_renders_for_finance_staff(): void
    {
        $this->publish('dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'year' => 2026, 'amount_minor' => 25000, 'currency' => 'XAF', 'issued_at' => '2026-03-01']);
        $this->actingAs($this->financeAdmin());

        $this->get('/admin/finance')->assertOk()->assertSee('SYSCOHADA');
        foreach (['entries', 'accounts', 'documents', 'statement-lines', 'budgets', 'periods', 'audit'] as $resource) {
            $this->get("/admin/finance/{$resource}")->assertOk();
        }
        foreach (['trial-balance', 'income-statement', 'balance-sheet', 'cash-position', 'projects', 'budget-vs-actual'] as $report) {
            $this->get("/admin/finance/reports/{$report}?from=2026-01-01&to=2026-12-31")->assertOk();
        }
        $this->get('/admin/finance/reports/general-ledger?account=4111&from=2026-01-01&to=2026-12-31')->assertOk()->assertSee('25 000');
        $this->get('/admin/finance/reports/trial-balance?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/admin/finance/entries/create')->assertOk();
        $this->get('/admin/finance/entries/'.DB::table('ledger_entries')->value('id'))->assertOk()->assertSee('VT-2026-000001');
        $this->get('/admin/finance/documents/'.DB::table('ledger_documents')->value('id'))->assertOk()->assertSee('FAC-2026-000001');
        $this->get('/admin/finance/exports/sage?from=2026-01-01&to=2026-12-31')->assertOk();
        $this->get('/admin/finance/entries/999999')->assertNotFound();
        $this->get('/admin/finance/documents/999999')->assertNotFound();
    }

    public function test_manual_entry_form_reversal_and_period_close(): void
    {
        $this->actingAs($this->financeAdmin());

        $this->post('/admin/finance/entries', ['journal' => 'CA', 'date' => '2026-04-01', 'description' => 'Fonds de caisse', 'lines' => [
            ['account_code' => '5710', 'debit_minor' => 5000], ['account_code' => '1010', 'credit_minor' => 5000], ['account_code' => '', 'debit_minor' => ''],
        ]])->assertRedirect();
        $id = DB::table('ledger_entries')->value('id');

        $this->post('/admin/finance/entries', ['journal' => 'CA', 'date' => '2026-04-01', 'description' => 'x', 'lines' => [
            ['account_code' => '5710', 'debit_minor' => 5000], ['account_code' => '1010', 'credit_minor' => 4000],
        ]])->assertSessionHasErrors('lines');

        $this->post("/admin/finance/entries/{$id}/reverse", ['reason' => 'doublon'])->assertRedirect();
        $this->post('/admin/finance/periods/close', ['year' => 2026, 'month' => 4])->assertRedirect('/admin/finance/periods');
        $this->post('/admin/finance/periods/close', ['year' => 2026, 'month' => 4])->assertSessionHasErrors();

        $this->assertSame(2, DB::table('ledger_entries')->count());
        $this->assertSame('closed', DB::table('ledger_periods')->where('month', 4)->value('status'));
    }

    public function test_statement_upload_and_budget_form(): void
    {
        $this->actingAs($this->financeAdmin());

        $file = UploadedFile::fake()->createWithContent('releve.csv', "date,reference,description,amount\n2026-03-02,R1,Virement,1000\n");
        $this->post('/admin/finance/statements', ['source' => 'bank', 'file' => $file])->assertRedirect('/admin/finance/statement-lines');
        $this->assertSame(1, DB::table('ledger_statement_lines')->count());

        $this->post('/admin/finance/budgets', ['year' => 2026, 'label' => 'Frais bancaires', 'amount_minor' => 10000, 'account_code' => '631'])->assertRedirect();
        $this->post('/admin/finance/accounts', ['code' => '6311', 'name' => 'Commissions MoMo', 'is_active' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('ledger_budgets')->count());
        $this->assertSame(3, DB::table('ledger_audit')->count());
    }
}
