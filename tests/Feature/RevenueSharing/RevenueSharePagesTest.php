<?php

declare(strict_types=1);

namespace Tests\Feature\RevenueSharing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class RevenueSharePagesTest extends TestCase
{
    use RefreshDatabase;
    use RevenueShareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
        $this->paid('I1', 10001);
        $this->paid('I2', 100, 'mystery_fee', 'manual', channel: 'manual');
    }

    public function test_outsiders_are_kept_out(): void
    {
        $this->get('/admin/finance/revenue-share')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/admin/finance/revenue-share')->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'is_finance' => false])->fresh())->get('/admin/finance/revenue-share')->assertForbidden();
        $this->actingAs($this->operatorUser())->get('/admin/finance/revenue-share')->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/operator/revenue-share')->assertForbidden();
    }

    public function test_the_dashboard_shows_what_is_owed_to_each_party(): void
    {
        $this->actingAs($this->financeAdmin());

        $this->get('/admin/finance/revenue-share?from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertSee('Part Opesware')->assertSee('7 201')->assertSee('2 900')
            ->assertSee('non mappé')->assertSee(route('admin.payments.show', 'I1'), false);
        $this->get('/admin/finance/revenue-share?from=2026-01-01&to=2026-12-31&unmapped=1')->assertOk();
        $this->get('/admin/finance/revenue-share?from=2026-12-01&to=2026-01-01')->assertSessionHasErrors('from');

        $csv = $this->get('/admin/finance/revenue-share/allocations.csv?from=2026-01-01&to=2026-12-31');
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('I1', $csv->streamedContent());
        $this->assertSame(5, substr_count(trim($csv->streamedContent()), "\n") + 1); // header + 4 rows

        $this->get('/admin/finance/revenue-share/statements/opesware?from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertSee('Opesware Technologies')->assertSee('7 201');
        $this->get('/admin/finance/revenue-share/statements/nobody')->assertNotFound();
        $this->get('/admin/finance/revenue-share/rules')->assertOk()->assertSee('certificate_printing')->assertSee('opesware 100 %');
    }

    public function test_finance_records_a_settlement_and_downloads_its_proof(): void
    {
        Storage::fake('local');
        $this->actingAs($this->financeAdmin());

        $this->post('/admin/finance/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 5000, 'settled_on' => '2026-04-02', 'reference' => 'VIR-77', 'method' => 'orange',
            'proof' => UploadedFile::fake()->image('recu.png'),
        ])->assertRedirect(route('admin.finance.revenue-share.index'));

        $id = (int) DB::table('revenue_settlements')->value('id');
        $this->get("/admin/finance/revenue-share/settlements/{$id}/proof")->assertOk()->assertDownload('recu.png');
        $this->post('/admin/finance/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 999999, 'settled_on' => '2026-04-02', 'reference' => 'X', 'method' => 'bank',
        ])->assertSessionHasErrors('amount_minor');
        $this->assertSame(1, DB::table('revenue_settlements')->count());
    }

    public function test_finance_adds_a_rule_version(): void
    {
        $this->actingAs($this->financeAdmin());

        $this->post('/admin/finance/revenue-share/rules', [
            'purpose' => 'registration', 'effective_from' => '2026-07-01', 'shares' => ['opesware' => '70'], 'reason' => 'Avenant n°1',
        ])->assertRedirect(route('admin.finance.revenue-share.rules'));
        $this->post('/admin/finance/revenue-share/rules', [
            'purpose' => 'registration', 'effective_from' => '2026-01-01', 'shares' => ['opesware' => '70'], 'reason' => 'retro',
        ])->assertSessionHasErrors('effective_from');

        $this->get('/admin/finance/revenue-share/rules')->assertOk()->assertSee('programmée')->assertSee('Avenant n°1');
        $this->assertSame(1, DB::table('revenue_share_audit')->where('action', 'rule.set')->count());
    }

    public function test_the_operator_view_is_read_only_and_scoped(): void
    {
        Storage::fake('local');
        $admin = $this->financeAdmin();
        $this->actingAs($admin)->post('/admin/finance/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 1000, 'settled_on' => '2026-04-02', 'reference' => 'VIR-9', 'method' => 'bank',
            'proof' => UploadedFile::fake()->create('v.pdf', 10, 'application/pdf'),
        ]);
        $id = (int) DB::table('revenue_settlements')->value('id');

        $this->actingAs($this->operatorUser());
        $this->get('/operator/revenue-share?from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertSee('Opesware Technologies')->assertSee('6 201')->assertSee('VIR-9')->assertDontSee('I1');
        $this->get('/operator/revenue-share/statement?from=2026-01-01&to=2026-12-31')->assertOk()->assertSee('6 201');
        $this->get("/operator/revenue-share/settlements/{$id}/proof")->assertOk();
        $this->post('/admin/finance/revenue-share/settlements', [])->assertForbidden();
    }
}
