<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Shared\Api\OpenApi\Registry;
use Tests\Support\ActsAsApiKey;
use Tests\TestCase;

final class AccountingApiTest extends TestCase
{
    use AccountingTestHelpers;
    use ActsAsApiKey;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
    }

    private function entry(): array
    {
        return ['journal' => 'OD', 'date' => '2026-03-01', 'description' => 'Apport initial', 'lines' => [
            ['account_code' => '5210', 'debit_minor' => 100000],
            ['account_code' => '1010', 'credit_minor' => 100000],
        ]];
    }

    public function test_requires_an_api_key_and_the_scope(): void
    {
        $admin = $this->financeAdmin();

        $this->getJson('/api/v1/accounting/entries')->assertUnauthorized();
        $this->getJson('/api/v1/accounting/entries', $this->apiKey($admin, ['directory:read']))
            ->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/accounting/entries', $this->entry(), $this->apiKey($admin, ['accounting:read']))->assertForbidden();
    }

    public function test_a_member_key_with_the_scope_is_still_refused_without_finance_rights(): void
    {
        $member = User::factory()->create(['is_admin' => false]);

        $this->getJson('/api/v1/accounting/entries', $this->apiKey($member, ['accounting:read']))
            ->assertForbidden()->assertJsonPath('status', 403);
    }

    public function test_finance_staff_post_list_show_and_reverse_entries(): void
    {
        $admin = $this->financeAdmin();
        $write = $this->apiKey($admin, ['accounting:read', 'accounting:write']);

        $created = $this->postJson('/api/v1/accounting/entries', $this->entry(), $write)->assertCreated()
            ->assertJsonPath('data.number', 'OD-2026-000001')->assertJsonPath('data.total_minor', 100000)->assertJsonCount(2, 'data.lines');
        $id = $created->json('data.id');

        $this->getJson('/api/v1/accounting/entries?journal=OD', $write)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.has_more', false);
        $this->getJson("/api/v1/accounting/entries/{$id}", $write)->assertOk()->assertJsonPath('data.lines.0.account_code', '5210');
        $this->getJson('/api/v1/accounting/entries/999999', $write)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');

        $this->postJson("/api/v1/accounting/entries/{$id}/reverse", ['reason' => 'erreur'], $write)->assertCreated()->assertJsonPath('data.reversal_of', $id);
        $this->postJson("/api/v1/accounting/entries/{$id}/reverse", ['reason' => 'encore'], $write)->assertStatus(409);

        $this->assertSame(2, DB::table('ledger_audit')->count());
    }

    public function test_an_unbalanced_entry_is_a_problem_422(): void
    {
        $body = $this->entry();
        $body['lines'][1]['credit_minor'] = 99999;

        $this->postJson('/api/v1/accounting/entries', $body, $this->apiKey($this->financeAdmin(), ['accounting:write']))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');
        $this->assertSame(0, DB::table('ledger_entries')->count());
    }

    public function test_unknown_account_and_closed_period_are_rejected(): void
    {
        $write = $this->apiKey($this->financeAdmin(), ['accounting:write']);
        $body = $this->entry();
        $body['lines'][0]['account_code'] = '9999';
        $this->postJson('/api/v1/accounting/entries', $body, $write)->assertStatus(422);

        $this->postJson('/api/v1/accounting/periods/close', ['year' => 2026, 'month' => 3], $write)->assertOk()->assertJsonPath('data.closed_periods', 1);
        $this->postJson('/api/v1/accounting/entries', $this->entry(), $write)->assertStatus(409);
    }

    public function test_reports_as_json_and_csv(): void
    {
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);
        $this->postJson('/api/v1/accounting/entries', $this->entry(), $key)->assertCreated();

        foreach (['trial-balance', 'income-statement', 'balance-sheet', 'cash-position', 'projects', 'budget-vs-actual'] as $report) {
            $this->getJson("/api/v1/accounting/reports/{$report}?from=2026-01-01&to=2026-12-31", $key)->assertOk()->assertJsonPath('data.report', $report);
        }
        $this->getJson('/api/v1/accounting/reports/trial-balance?from=2026-01-01&to=2026-12-31', $key)
            ->assertJsonPath('data.totals.debit_minor', 100000)->assertJsonPath('data.totals.credit_minor', 100000);
        $this->getJson('/api/v1/accounting/reports/general-ledger', $key)->assertStatus(422);
        $this->getJson('/api/v1/accounting/reports/nope', $key)->assertNotFound();

        $csv = $this->get('/api/v1/accounting/reports/trial-balance?from=2026-01-01&to=2026-12-31&format=csv', $key)->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('5210', $csv->streamedContent());
    }

    public function test_sage_export_layout(): void
    {
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);
        $this->postJson('/api/v1/accounting/entries', $this->entry() + ['reference' => '=HYPERLINK()'], $key)->assertCreated();

        $lines = explode("\n", trim(substr($this->get('/api/v1/accounting/exports/sage?from=2026-01-01&to=2026-12-31', $key)->assertOk()->streamedContent(), 3)));

        $this->assertSame('"Code journal";Date;"N° pièce";"N° compte général";"Libellé écriture";Débit;Crédit;Référence;"Section analytique";Devise', $lines[0]);
        $this->assertSame('OD;010326;OD-2026-000001;5210;"Apport initial";100000;;HYPERLINK();;XAF', $lines[1]);
        $this->assertSame('OD;010326;OD-2026-000001;1010;"Apport initial";;100000;HYPERLINK();;XAF', $lines[2]);
    }

    public function test_sage_and_report_csv_keep_negative_numbers_intact(): void
    {
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);
        $this->postJson('/api/v1/accounting/entries', $this->entry() + ['reference' => '-500'], $key)->assertCreated();

        $lines = explode("\n", trim(substr($this->get('/api/v1/accounting/exports/sage?from=2026-01-01&to=2026-12-31', $key)->assertOk()->streamedContent(), 3)));
        $this->assertSame('OD;010326;OD-2026-000001;5210;"Apport initial";100000;;-500;;XAF', $lines[1]);
        $this->assertStringNotContainsString("'-500", implode("\n", $lines));
    }

    public function test_statement_import_auto_reconciles_by_reference_and_is_idempotent(): void
    {
        $this->publish('payments.payment.succeeded.v1', $this->payment('A', 25000));
        $this->publish('payments.payment.succeeded.v1', $this->payment('B', 25000));
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);
        $csv = "date,reference,description,amount\n2026-03-02,TX-B,MoMo in,25000\n2026-03-03,UNKNOWN,MoMo in,777\n";

        $this->postJson('/api/v1/accounting/statements', ['source' => 'mtn', 'csv' => $csv], $key)->assertCreated()
            ->assertJsonPath('data', ['imported' => 2, 'skipped' => 0, 'matched' => 1]);
        $this->postJson('/api/v1/accounting/statements', ['source' => 'mtn', 'csv' => $csv], $key)->assertCreated()
            ->assertJsonPath('data', ['imported' => 0, 'skipped' => 2, 'matched' => 0]);

        $matched = DB::table('ledger_statement_lines')->where('external_ref', 'TX-B')->value('matched_line_id');
        $this->assertSame('TX-B', DB::table('ledger_lines')->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')->where('ledger_lines.id', $matched)->value('reference'));

        $this->getJson('/api/v1/accounting/statement-lines?unmatched=1', $key)->assertOk()->assertJsonCount(1, 'data');

        $unknown = DB::table('ledger_statement_lines')->where('external_ref', 'UNKNOWN')->value('id');
        $lineA = DB::table('ledger_lines')->where('account_code', '5521')->whereNotIn('id', [$matched])->value('id');
        $this->postJson('/api/v1/accounting/statements/reconcile', ['source' => 'mtn', 'statement_line_id' => $unknown, 'ledger_line_id' => $lineA], $key)
            ->assertStatus(422); // wrong amount

        $this->postJson('/api/v1/accounting/statements', ['source' => 'mtn', 'csv' => "date,reference\n2026-01-01,x"], $key)->assertStatus(422);
    }

    public function test_budgets_and_budget_vs_actual(): void
    {
        $this->publish('projects.expense.recorded.v1', ['expense_id' => 'E1', 'project_id' => 3, 'amount_minor' => 20000, 'currency' => 'XAF', 'category' => 'x', 'recorded_by' => 1, 'recorded_at' => '2026-03-04']);
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);

        $this->putJson('/api/v1/accounting/budgets', ['year' => 2026, 'label' => 'Charges projet 3', 'amount_minor' => 50000, 'account_code' => '6', 'project_id' => 3], $key)->assertOk();
        $this->putJson('/api/v1/accounting/budgets', ['year' => 2026, 'label' => 'Charges projet 3', 'amount_minor' => 80000, 'account_code' => '6', 'project_id' => 3], $key)->assertOk();
        $this->putJson('/api/v1/accounting/budgets', ['year' => 2026, 'label' => 'x', 'amount_minor' => 1], $key)->assertStatus(422);

        $this->getJson('/api/v1/accounting/reports/budget-vs-actual?year=2026', $key)->assertOk()
            ->assertJsonPath('data.rows.0.budget_minor', 80000)->assertJsonPath('data.rows.0.actual_minor', 20000)->assertJsonPath('data.rows.0.variance_minor', 60000);
        $this->assertSame(1, DB::table('ledger_budgets')->count());
    }

    public function test_accounts_can_be_added_but_mapped_ones_not_deactivated(): void
    {
        $key = $this->apiKey($this->financeAdmin(), ['accounting:read', 'accounting:write']);

        $this->putJson('/api/v1/accounting/accounts', ['code' => '52101', 'name' => 'Banque Afriland'], $key)->assertOk();
        $this->assertSame('5210', DB::table('ledger_accounts as a')->join('ledger_accounts as p', 'p.id', '=', 'a.parent_id')->where('a.code', '52101')->value('p.code'));
        $this->putJson('/api/v1/accounting/accounts', ['code' => '5521', 'name' => 'MTN', 'is_active' => false], $key)->assertStatus(409);
        $this->getJson('/api/v1/accounting/accounts?limit=100', $key)->assertOk()->assertJsonPath('meta.limit', 100);
    }

    public function test_every_route_is_in_openapi(): void
    {
        $ops = collect($this->app->make(Registry::class)->operations())->map(fn ($o) => $o->method.' '.$o->path);

        foreach (['GET /accounting/entries', 'GET /accounting/reports/{report}', 'GET /accounting/exports/sage', 'POST /accounting/entries',
            'POST /accounting/entries/{id}/reverse', 'POST /accounting/periods/close', 'POST /accounting/statements', 'PUT /accounting/budgets'] as $op) {
            $this->assertContains($op, $ops);
        }
    }
}
