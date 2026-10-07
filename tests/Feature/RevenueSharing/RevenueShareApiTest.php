<?php

declare(strict_types=1);

namespace Tests\Feature\RevenueSharing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Shared\Api\OpenApi\Registry;
use Tests\Support\ActsAsApiKey;
use Tests\TestCase;

final class RevenueShareApiTest extends TestCase
{
    use ActsAsApiKey;
    use RefreshDatabase;
    use RevenueShareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
        $this->paid('I1', 10001);
        $this->paid('I2', 500, 'donation', 'orange_money', channel: 'orange_money');
    }

    public function test_requires_a_key_the_scope_and_finance_or_operator_rights(): void
    {
        $admin = $this->financeAdmin();

        $this->getJson('/api/v1/revenue-share/summary')->assertUnauthorized();
        $this->getJson('/api/v1/revenue-share/summary', $this->apiKey($admin, ['accounting:read']))
            ->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/api/v1/revenue-share/summary', $this->apiKey(User::factory()->create(), ['revenue_share:read']))
            ->assertForbidden()->assertJsonPath('status', 403);
        $this->postJson('/api/v1/revenue-share/settlements', [], $this->apiKey($admin, ['revenue_share:read']))->assertForbidden();
    }

    public function test_finance_reads_everything(): void
    {
        $key = $this->apiKey($this->financeAdmin(), ['revenue_share:read']);

        $this->getJson('/api/v1/revenue-share/summary?from=2026-03-01&to=2026-03-31', $key)->assertOk()
            ->assertJsonPath('data.collected_minor', 10501)
            ->assertJsonPath('data.beneficiaries.0.beneficiary', 'fecapme')
            ->assertJsonPath('data.beneficiaries.0.share_minor', 3300)
            ->assertJsonPath('data.beneficiaries.1.share_minor', 7201)
            ->assertJsonPath('data.beneficiaries.1.outstanding_minor', 7201);
        $this->getJson('/api/v1/revenue-share/allocations?limit=3', $key)->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/v1/revenue-share/allocations?intent_id=I1&beneficiary=opesware', $key)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount_minor', 7201)->assertJsonPath('data.0.percent_bp', 7200);
        $this->getJson('/api/v1/revenue-share/rules', $key)->assertOk()->assertJsonCount(7, 'data.rules');
        $this->getJson('/api/v1/revenue-share/statements/opesware?from=2026-01-01&to=2026-12-31', $key)->assertOk()->assertJsonPath('data.closing_minor', 7201);
        $this->getJson('/api/v1/revenue-share/statements/nobody', $key)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/api/v1/revenue-share/summary?from=2026-04-01&to=2026-03-01', $key)->assertStatus(422);
    }

    public function test_finance_records_a_settlement_with_a_proof(): void
    {
        Storage::fake('local');
        $key = $this->apiKey($this->financeAdmin(), ['revenue_share:read', 'revenue_share:write']);

        $this->post('/api/v1/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 7000, 'settled_on' => '2026-04-01', 'reference' => 'VIR-1', 'method' => 'bank',
            'proof' => UploadedFile::fake()->create('virement.pdf', 20, 'application/pdf'),
        ], $key)->assertCreated()->assertJsonStructure(['data' => ['id']]);

        $path = DB::table('revenue_settlements')->value('proof_path');
        Storage::disk('local')->assertExists($path);
        $this->getJson('/api/v1/revenue-share/settlements', $key)->assertOk()->assertJsonPath('data.0.has_proof', true)->assertJsonPath('data.0.amount_minor', 7000);

        $this->postJson('/api/v1/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 202, 'settled_on' => '2026-04-01', 'reference' => 'VIR-2', 'method' => 'bank',
        ], $key)->assertStatus(409)->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/revenue-share/settlements', ['beneficiary' => 'opesware'], $key)->assertStatus(422);
    }

    public function test_an_operator_sees_aggregates_and_only_its_own_data(): void
    {
        $operator = $this->operatorUser();
        $key = $this->apiKey($operator, ['revenue_share:read', 'revenue_share:write']);

        $this->getJson('/api/v1/revenue-share/summary?from=2026-01-01&to=2026-12-31', $key)->assertOk()
            ->assertJsonCount(1, 'data.beneficiaries')->assertJsonPath('data.beneficiaries.0.beneficiary', 'opesware')
            ->assertJsonMissingPath('data.by_purpose.0.fecapme_minor');
        $this->getJson('/api/v1/revenue-share/allocations', $key)->assertForbidden();
        $this->getJson('/api/v1/revenue-share/statements/opesware', $key)->assertOk();
        $this->getJson('/api/v1/revenue-share/statements/fecapme', $key)->assertNotFound();
        $this->getJson('/api/v1/revenue-share/settlements?beneficiary=fecapme', $key)->assertOk();
        $this->postJson('/api/v1/revenue-share/settlements', [
            'beneficiary' => 'opesware', 'amount_minor' => 1, 'settled_on' => '2026-04-01', 'reference' => 'X', 'method' => 'bank',
        ], $key)->assertForbidden();
    }

    public function test_operations_are_in_the_openapi_document(): void
    {
        $ids = array_map(fn ($op) => $op->operationId, app(Registry::class)->operations());

        foreach (['getRevenueShareSummary', 'listRevenueAllocations', 'listRevenueSettlements', 'listRevenueSplitRules', 'getRevenueShareStatement', 'recordRevenueSettlement'] as $id) {
            $this->assertContains($id, $ids);
        }
    }
}
