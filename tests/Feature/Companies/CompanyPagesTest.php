<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\User;
use Application\Companies\Commands\UploadCompanyDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyDocument;

final class CompanyPagesTest extends CompaniesTestCase
{
    public function test_member_registers_and_edits_their_company_on_the_web(): void
    {
        $user = $this->voter('Owner');

        $this->actingAs($user)->get('/account/company')->assertOk()->assertSee('Register company');

        $this->actingAs($user)->post('/account/company', ['legal_name' => 'Brasseries Test SA', 'region' => 'littoral', 'sectors' => ['agriculture']])
            ->assertRedirect(route('account.company.show'));
        $company = Company::query()->where('legal_name', 'Brasseries Test SA')->firstOrFail();

        $this->actingAs($user)->get('/account/company')->assertOk()->assertSee('Brasseries Test SA')->assertSee('Institutional/Corporate Partner', false);

        $this->actingAs($user)->from('/account/company')->put('/account/company', ['legal_name' => 'Brasseries Test SA', 'tax_id' => 'bad'])
            ->assertRedirect('/account/company')->assertSessionHasErrors('tax_id');

        $this->actingAs($user)->put('/account/company', ['legal_name' => 'Brasseries Test SA', 'city' => 'Douala', 'tax_id' => '', 'sectors' => ['energy']])
            ->assertSessionHasNoErrors();
        $this->assertSame('Douala', $company->fresh()->city);

        $this->actingAs($user)->post('/account/company/offerings', ['kind' => 'product', 'name' => 'Beer'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/account/company/members', ['email' => 'nobody@example.com', 'role' => 'staff'])->assertSessionHasErrors('email');
    }

    public function test_guests_and_unapproved_users_cannot_reach_company_pages(): void
    {
        $this->get('/account/company')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/account/company')->assertRedirect(route('account.show'));
    }

    public function test_documents_download_only_for_their_company(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $file = UploadedFile::fake()->createWithContent('statutes.pdf', "%PDF-1.4\n%x\n");
        $id = $this->bus()->dispatch(new UploadCompanyDocument($company->id, $owner->id, 'statutes', $file->getRealPath(), 'statutes.pdf'));

        $this->actingAs($owner)->get("/account/company/documents/{$id}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $other = $this->voter('Other');
        $this->companyFor($other, ['legal_name' => 'Other SA']);
        $this->actingAs($other)->get("/account/company/documents/{$id}")->assertNotFound();
        $this->actingAs($other)->delete("/account/company/documents/{$id}")->assertNotFound();
        $this->assertNotNull(CompanyDocument::query()->find($id));
    }

    public function test_admin_list_filters_detail_status_and_review(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner, ['legal_name' => 'Douala Port Services'], ['energy']);
        $this->companyFor($this->voter('Second', 'micro-small-enterprise'), ['legal_name' => 'Yaoundé Agro', 'region' => 'centre'], ['agriculture']);
        $admin = $this->admin();

        $this->actingAs($owner)->get('/admin/companies')->assertForbidden();

        $this->actingAs($admin)->get('/admin/companies')->assertOk()->assertSee('Douala Port Services')->assertSee('Yaoundé Agro');
        $this->actingAs($admin)->get('/admin/companies?sector=energy')->assertOk()->assertSee('Douala Port Services')->assertDontSee('Yaoundé Agro');
        $this->actingAs($admin)->get('/admin/companies?region=centre')->assertOk()->assertDontSee('Douala Port Services')->assertSee('Yaoundé Agro');
        $this->actingAs($admin)->get('/admin/companies?tier=micro-small-enterprise')->assertOk()->assertDontSee('Douala Port Services')->assertSee('Yaoundé Agro');
        $this->actingAs($admin)->get('/admin/companies?status=suspended')->assertOk()->assertDontSee('Yaoundé Agro');
        $this->actingAs($admin)->get('/admin/companies?q=port')->assertOk()->assertSee('Douala Port Services')->assertDontSee('Yaoundé Agro');

        $this->actingAs($admin)->get("/admin/companies/{$company->id}")->assertOk()->assertSee('Douala Port Services');
        $this->actingAs($admin)->get('/admin/companies/999999')->assertNotFound();

        $this->actingAs($admin)->post("/admin/companies/{$company->id}/status", ['status' => 'suspended'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $company->fresh()->status);
        $this->actingAs($admin)->put("/admin/companies/{$company->id}", ['legal_name' => 'Douala Port Services', 'city' => 'Douala'])->assertSessionHasNoErrors();
        $this->assertSame('Douala', $company->fresh()->city);

        $file = UploadedFile::fake()->createWithContent('rccm.pdf', "%PDF-1.4\n%x\n");
        $doc = $this->bus()->dispatch(new UploadCompanyDocument($company->id, $owner->id, 'rccm', $file->getRealPath(), 'rccm.pdf'));
        $this->actingAs($admin)->post("/admin/companies/documents/{$doc}/review", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post("/admin/companies/documents/{$doc}/review", ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', CompanyDocument::query()->findOrFail($doc)->status);
        $this->actingAs($admin)->get("/admin/companies/documents/{$doc}")->assertOk();
    }

    public function test_admin_export_streams_a_filtered_csv_safe_from_formula_injection(): void
    {
        $this->companyFor($this->voter('One'), ['legal_name' => '=HYPERLINK("http://evil")', 'region' => 'west']);
        $this->companyFor($this->voter('Two'), ['legal_name' => 'Plain SARL', 'region' => 'centre'], ['energy']);

        $response = $this->actingAs($this->admin())->get('/admin/companies/export?region=west');
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();

        $this->assertStringContainsString('legal_name', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Plain SARL', $csv);
        $this->assertStringNotContainsString('tax_id,', $csv);
    }
}
