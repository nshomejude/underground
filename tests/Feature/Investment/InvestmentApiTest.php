<?php

declare(strict_types=1);

namespace Tests\Feature\Investment;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Shared\Api\OpenApi\Registry;

final class InvestmentApiTest extends InvestmentTestCase
{
    private const ALL = ['investment:read', 'investment:write', 'financials:read', 'financials:write'];

    public function test_every_route_requires_a_key_a_scope_and_is_in_openapi(): void
    {
        $expected = [
            'api.v1.investment.index' => 'investment:read', 'api.v1.investment.mine' => 'investment:read', 'api.v1.investment.show' => 'investment:read',
            'api.v1.investment.interests.index' => 'investment:read', 'api.v1.investment.interests.mine' => 'investment:read', 'api.v1.investment.documents.show' => 'investment:read',
            'api.v1.investment.store' => 'investment:write', 'api.v1.investment.update' => 'investment:write', 'api.v1.investment.publish' => 'investment:write',
            'api.v1.investment.close' => 'investment:write', 'api.v1.investment.follow' => 'investment:write', 'api.v1.investment.unfollow' => 'investment:write',
            'api.v1.investment.interests.store' => 'investment:write', 'api.v1.investment.interests.decide' => 'investment:write',
            'api.v1.financials.index' => 'financials:read', 'api.v1.financials.show' => 'financials:read', 'api.v1.analytics.company-growth' => 'financials:read',
            'api.v1.financials.save' => 'financials:write', 'api.v1.financials.destroy' => 'financials:write', 'api.v1.financials.submit' => 'financials:write',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            foreach (['api.key', 'throttle:api-tier', 'api.meter', 'api.scope:'.$scope] as $m) {
                $this->assertContains($m, $middleware, $name);
            }
        }

        $operations = array_map(fn ($op) => $op->operationId, $this->app->make(Registry::class)->operations());
        $this->assertCount(20, array_intersect($operations, [
            'listInvestmentOpportunities', 'listMyInvestmentOpportunities', 'getInvestmentOpportunity', 'createInvestmentOpportunity', 'updateInvestmentOpportunity',
            'publishInvestmentOpportunity', 'closeInvestmentOpportunity', 'followInvestmentOpportunity', 'unfollowInvestmentOpportunity', 'listInvestmentInterests',
            'listMyInvestmentInterests', 'expressInvestmentInterest', 'decideInvestmentAccess', 'downloadInvestmentDocument', 'listMyFinancialReports',
            'getMyFinancialReport', 'saveMyFinancialReport', 'deleteMyFinancialReport', 'submitMyFinancialReport', 'getCompanyGrowth',
        ]));
        $this->assertSame('financials:read', config('api.webhooks.events')['companies.financials.submitted.v1']);
        $this->assertArrayHasKey('investment:write', config('api.scopes'));
    }

    public function test_missing_key_and_scope_are_problem_json(): void
    {
        $this->getJson('/api/v1/investment-opportunities')->assertUnauthorized();
        $user = $this->investor();
        $this->getJson('/api/v1/investment-opportunities', $this->apiKey($user, ['companies:read']))
            ->assertForbidden()->assertJsonPath('required_scope', 'investment:read');
        $this->getJson('/api/v1/companies/me/financials', $this->apiKey($user, ['investment:read']))
            ->assertForbidden()->assertJsonPath('required_scope', 'financials:read');
    }

    public function test_company_lifecycle_and_investor_flow_over_the_api(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $ownerKey = $this->apiKey($owner, self::ALL);

        $this->postJson('/api/v1/investment-opportunities', ['title' => 'x'], $ownerKey)->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/investment-opportunities', $this->roundData(['instrument' => 'crypto']), $ownerKey)->assertUnprocessable();

        $id = $this->postJson('/api/v1/investment-opportunities', $this->roundData(), $ownerKey)->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.currency', 'XAF')
            ->assertJsonPath('data.traction.awards.0', 'Best SME 2024')->json('data.id');

        $this->patchJson("/api/v1/investment-opportunities/{$id}", ['min_ticket_minor' => 99_000_000], $ownerKey)->assertUnprocessable()->assertJsonPath('field', 'min_ticket_minor');
        $this->patchJson("/api/v1/investment-opportunities/{$id}", ['summary' => 'Updated'], $ownerKey)->assertOk()->assertJsonPath('data.summary', 'Updated');
        $this->postJson("/api/v1/investment-opportunities/{$id}/publish", [], $ownerKey)->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson("/api/v1/investment-opportunities/{$id}/publish", [], $ownerKey)->assertStatus(409);

        // Investor browses, filters and expresses interest.
        $investor = $this->investor();
        $invKey = $this->apiKey($investor, self::ALL);
        $this->getJson('/api/v1/investment-opportunities?instrument=equity&sector=agriculture', $invKey)->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.company.sectors.0', 'agriculture')->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/v1/investment-opportunities?instrument=debt', $invKey)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/investment-opportunities/{$id}", $invKey)->assertOk()->assertJsonPath('data.documents.count', 0)->assertJsonMissingPath('data.interests');

        $interest = $this->postJson("/api/v1/investment-opportunities/{$id}/interests", ['request_documents' => true, 'ticket_minor' => 5_000_000], $invKey)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/investment-interests/mine', $invKey)->assertOk()->assertJsonPath('data.0.access', 'requested');
        $this->putJson("/api/v1/investment-opportunities/{$id}/follow", [], $invKey)->assertNoContent();

        // Only the company decides; another opportunity id in the URL is 404.
        $this->postJson("/api/v1/investment-opportunities/{$id}/interests/{$interest}/decision", ['grant' => true], $invKey)->assertNotFound();
        $this->postJson('/api/v1/investment-opportunities/999/interests/'.$interest.'/decision', ['grant' => true], $ownerKey)->assertNotFound();
        $this->getJson("/api/v1/investment-opportunities/{$id}/interests", $ownerKey)->assertOk()->assertJsonPath('data.0.investor.organisation', 'Investor Capital');
        $this->postJson("/api/v1/investment-opportunities/{$id}/interests/{$interest}/decision", ['grant' => true], $ownerKey)->assertOk()->assertJsonPath('data.access', 'granted');
        $this->assertCount(1, $this->recordedEvents('investment.access.granted.v1'));

        $this->getJson('/api/v1/investment-opportunities/mine', $ownerKey)->assertOk()->assertJsonPath('data.0.interests', 1);
        $this->postJson("/api/v1/investment-opportunities/{$id}/close", ['reason' => 'nope'], $ownerKey)->assertUnprocessable();
        $this->postJson("/api/v1/investment-opportunities/{$id}/close", ['reason' => 'funded'], $ownerKey)->assertOk()->assertJsonPath('data.close_reason', 'funded');

        // Closed rounds leave the listing but stay readable by investors who engaged.
        $this->getJson('/api/v1/investment-opportunities', $invKey)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/investment-opportunities/{$id}", $invKey)->assertOk();
        $this->getJson("/api/v1/investment-opportunities/{$id}", $this->apiKey($this->investor('Late'), self::ALL))->assertNotFound();
    }

    public function test_non_audience_and_outsiders_get_404(): void
    {
        $id = $this->roundFor($this->voter('Owner'), publish: false);
        $nobody = $this->voter('Member without company'); // approved member, not an investor, no company
        $key = $this->apiKey($nobody, self::ALL);

        $this->getJson('/api/v1/investment-opportunities', $key)->assertNotFound();
        $this->getJson("/api/v1/investment-opportunities/{$id}", $key)->assertNotFound();
        $this->patchJson("/api/v1/investment-opportunities/{$id}", ['title' => 'Mine now'], $key)->assertNotFound();
        $this->postJson('/api/v1/investment-opportunities', $this->roundData(), $key)->assertNotFound();
        $this->getJson("/api/v1/investment-opportunities/{$id}", $this->apiKey($this->investor(), self::ALL))->assertNotFound();
    }

    public function test_financials_crud_by_year_and_submit(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $key = $this->apiKey($owner, self::ALL);

        $this->getJson('/api/v1/companies/me/financials/2024', $key)->assertNotFound();
        $this->putJson('/api/v1/companies/me/financials/2024', ['revenue_minor' => -5], $key)->assertUnprocessable();
        $this->putJson('/api/v1/companies/me/financials/2024', ['revenue_minor' => 80_000_000, 'net_profit_minor' => -2_000_000, 'employees' => 12], $key)->assertOk()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.net_profit_minor', -2_000_000);
        $this->postJson('/api/v1/companies/me/financials/2024/submit', [], $key)->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->putJson('/api/v1/companies/me/financials/2024', ['revenue_minor' => 81_000_000], $key)->assertOk()
            ->assertJsonPath('data.revision', 2)->assertJsonPath('data.revisions.0.figures.revenue_minor', 80_000_000);
        $this->deleteJson('/api/v1/companies/me/financials/2024', [], $key)->assertStatus(409);
        $this->getJson('/api/v1/companies/me/financials', $key)->assertOk()->assertJsonPath('data.0.fiscal_year', 2024);

        $this->getJson('/api/v1/companies/me/financials', $this->apiKey($this->voter('Outsider'), self::ALL))->assertNotFound();
        $this->getJson('/api/v1/analytics/company-growth', $key)->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/api/v1/analytics/company-growth?group_by=company', $this->apiKey($this->investor(), self::ALL))->assertForbidden();
        $this->getJson('/api/v1/analytics/company-growth?group_by=region&suppress=0', $this->apiKey($this->staffMember(), self::ALL))->assertOk()
            ->assertJsonPath('meta.group_by', 'region')->assertJsonPath('meta.suppressed_below', null);
    }
}
