<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use Application\Companies\Commands\ChangeCompanyStatus;
use Application\Companies\Commands\SaveCompanyRecord;
use Application\Companies\Support\CompanyRecords;
use Illuminate\Support\Facades\Route;
use Shared\Api\OpenApi\Registry;

final class CompanyApiTest extends CompaniesTestCase
{
    private const ALL = ['companies:read', 'companies:write'];

    public function test_every_route_requires_a_key_a_scope_and_the_tier_limiter(): void
    {
        $expected = [
            'api.v1.companies.index' => 'companies:read', 'api.v1.companies.me' => 'companies:read',
            'api.v1.companies.show' => 'companies:read', 'api.v1.companies.records' => 'companies:read',
            'api.v1.companies.store' => 'companies:write', 'api.v1.companies.update' => 'companies:write',
            'api.v1.companies.records.store' => 'companies:write', 'api.v1.companies.records.update' => 'companies:write',
            'api.v1.companies.records.destroy' => 'companies:write',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $name);
            $this->assertContains('throttle:api-tier', $middleware, $name);
            $this->assertContains('api.meter', $middleware, $name);
            $this->assertContains('api.scope:'.$scope, $middleware, $name);
        }

        $operations = array_map(fn ($op) => $op->operationId, $this->app->make(Registry::class)->operations());
        foreach (['listCompanies', 'getMyCompany', 'getCompany', 'listCompanyRecords', 'registerCompany', 'updateMyCompany', 'addCompanyRecord', 'replaceCompanyRecord', 'removeCompanyRecord'] as $id) {
            $this->assertContains($id, $operations);
        }
        $this->assertSame('companies:read', config('api.webhooks.events')['companies.company.registered.v1']);
    }

    public function test_no_key_is_401_and_a_missing_scope_is_403_problem_json(): void
    {
        $this->getJson('/api/v1/companies')->assertUnauthorized();

        $user = $this->voter();
        $this->getJson('/api/v1/companies', $this->apiKey($user, ['directory:read']))
            ->assertForbidden()->assertJsonPath('required_scope', 'companies:read');
        $this->patchJson('/api/v1/companies/me', ['city' => 'X'], $this->apiKey($user, ['companies:read']))->assertForbidden();
    }

    public function test_register_read_and_update_my_company(): void
    {
        $user = $this->voter();
        $key = $this->apiKey($user, self::ALL);

        $this->getJson('/api/v1/companies/me', $key)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');

        $this->postJson('/api/v1/companies', ['legal_name' => 'Sodecoton SA', 'region' => 'north', 'tax_id' => 'M041200012345A', 'sectors' => ['agriculture']], $key)
            ->assertCreated();
        $this->postJson('/api/v1/companies', ['legal_name' => 'Again'], $key)->assertStatus(409);

        $this->getJson('/api/v1/companies/me', $key)->assertOk()
            ->assertJsonPath('data.legal_name', 'Sodecoton SA')
            ->assertJsonPath('data.your_role', 'owner')
            ->assertJsonPath('data.tax_id_last4', '345A')
            ->assertJsonMissingPath('data.tax_id')
            ->assertJsonPath('data.plan.tier', 'institutional-partner');

        $this->patchJson('/api/v1/companies/me', ['city' => 'Garoua', 'region' => 'mars'], $key)->assertUnprocessable();
        $this->patchJson('/api/v1/companies/me', ['city' => 'Garoua', 'sectors' => ['energy']], $key)->assertOk()
            ->assertJsonPath('data.city', 'Garoua')
            ->assertJsonPath('data.sectors.0.slug', 'energy');
        $this->assertCount(1, $this->recordedEvents('companies.company.updated.v1'));
    }

    public function test_search_lists_only_active_companies_with_public_fields_and_cursor(): void
    {
        $a = $this->companyFor($this->voter('A'), ['legal_name' => 'Alpha Agro SARL', 'region' => 'west', 'tax_id' => 'M041200012345A']);
        $this->companyFor($this->voter('B'), ['legal_name' => 'Beta Energie SA', 'region' => 'littoral'], ['energy']);
        $hidden = $this->companyFor($this->voter('C'), ['legal_name' => 'Gamma Agro'], ['agriculture']);
        $this->bus()->dispatch(new ChangeCompanyStatus($hidden->id, $this->admin()->id, 'suspended'));
        $key = $this->apiKey($this->voter('Viewer'), ['companies:read']);

        $this->getJson('/api/v1/companies?q=agro', $key)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id)
            ->assertJsonMissingPath('data.0.tax_id_last4')->assertJsonMissingPath('data.0.email');
        $this->getJson('/api/v1/companies?sector=energy', $key)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.legal_name', 'Beta Energie SA');
        $this->getJson('/api/v1/companies?region=west', $key)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/companies?region=mars', $key)->assertUnprocessable();

        $page = $this->getJson('/api/v1/companies?limit=1', $key)->assertOk()->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/v1/companies?limit=1&cursor='.$page->json('meta.next_cursor'), $key)->assertOk()->assertJsonPath('meta.has_more', false);

        $this->getJson('/api/v1/companies/'.$a->slug, $key)->assertOk()->assertJsonPath('data.id', $a->id);
        $this->getJson('/api/v1/companies/'.$hidden->id, $key)->assertNotFound();
    }

    public function test_people_are_public_only_and_without_contacts_for_outsiders(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        foreach ([['full_name' => 'Public CEO', 'role' => 'ceo', 'email' => 'ceo@acme.cm', 'is_public' => true], ['full_name' => 'Secret CFO', 'role' => 'finance', 'is_public' => false]] as $p) {
            $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::PERSON, $company->id, $owner->id, $p));
        }
        $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::OFFERING, $company->id, $owner->id, ['kind' => 'service', 'name' => 'Draft', 'is_published' => false]));

        $outsider = $this->apiKey($this->voter('Outsider'), ['companies:read']);
        $this->getJson("/api/v1/companies/{$company->id}/people", $outsider)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'Public CEO')->assertJsonMissingPath('data.0.email');
        $this->getJson("/api/v1/companies/{$company->id}/products", $outsider)->assertOk()->assertJsonCount(0, 'data');

        $mine = $this->apiKey($owner, ['companies:read']);
        $this->getJson("/api/v1/companies/{$company->id}/people", $mine)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.email', 'ceo@acme.cm');
    }

    public function test_record_crud_through_the_api_is_owner_scoped(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);
        $key = $this->apiKey($owner, self::ALL);

        $id = $this->postJson('/api/v1/companies/me/products', ['kind' => 'product', 'name' => 'Cocoa beans', 'hs_code' => '1801', 'price_from_minor' => 1500], $key)
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/companies/me/branches', ['name' => ''], $key)->assertUnprocessable();
        $this->patchJson("/api/v1/companies/me/products/{$id}", ['kind' => 'product', 'name' => 'Cocoa (grade 1)'], $key)->assertOk();
        $this->getJson('/api/v1/companies/me', $key)->assertJsonPath('data.products.0.name', 'Cocoa (grade 1)');

        $intruder = $this->voter('Intruder');
        $this->companyFor($intruder, ['legal_name' => 'Other']);
        $this->deleteJson("/api/v1/companies/me/products/{$id}", [], $this->apiKey($intruder, self::ALL))->assertNotFound();
        $this->deleteJson("/api/v1/companies/me/products/{$id}", [], $key)->assertNoContent();
    }
}
