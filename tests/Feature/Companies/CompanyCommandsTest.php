<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use Application\Companies\Commands\AddCompanyMember;
use Application\Companies\Commands\ChangeCompanyStatus;
use Application\Companies\Commands\RegisterCompany;
use Application\Companies\Commands\RemoveCompanyMember;
use Application\Companies\Commands\RemoveCompanyRecord;
use Application\Companies\Commands\ReviewCompanyDocument;
use Application\Companies\Commands\SaveCompanyRecord;
use Application\Companies\Commands\UpdateCompanyProfile;
use Application\Companies\Commands\UploadCompanyDocument;
use Application\Companies\Queries\CompanyCardsForMembers;
use Application\Companies\Support\CompanyRecords;
use Domain\Shared\Contracts\CurrentCompany;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Companies\Models\CompanyBranch;
use Infrastructure\Companies\Models\CompanyDocument;
use Shared\Bus\QueryBus;

final class CompanyCommandsTest extends CompaniesTestCase
{
    public function test_registering_makes_the_user_owner_links_sectors_and_records_the_event(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner, ['tax_id' => 'M041200012345A'], ['energy', 'agriculture']);

        $this->assertSame('acme-cameroun-sarl', $company->slug);
        $this->assertSame('active', $company->status);
        $this->assertSame('345A', $company->tax_id_last4);
        $this->assertSame('M041200012345A', $company->tax_id);
        $this->assertNotSame('M041200012345A', DB::table('companies')->value('tax_id'), 'NIU is encrypted at rest');
        $this->assertSame($company->id, $this->app->make(CurrentCompany::class)->idFor($owner->id));
        $this->assertSame([['id' => DB::table('sectors')->where('slug', 'energy')->value('id'), 'slug' => 'energy', 'name' => 'Energy', 'is_primary' => true]], array_slice($company->sectorList(), 0, 1));

        $events = $this->recordedEvents('companies.company.registered.v1');
        $this->assertCount(1, $events);
        $this->assertSame(['company_id' => $company->id, 'member_id' => $owner->id, 'name' => 'Acme Cameroun SARL', 'sector_slugs' => ['energy', 'agriculture'], 'region' => 'littoral'], $events[0]['payload']);
    }

    public function test_a_user_acts_for_one_company_only(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);

        $this->expectException(RuleViolation::class);
        $this->companyFor($owner, ['legal_name' => 'Second']);
    }

    public function test_unknown_sectors_regions_and_bad_tax_ids_are_rejected(): void
    {
        $owner = $this->voter('Owner');

        foreach ([[['legal_name' => 'X'], ['nope'], 'sectors'], [['legal_name' => 'X', 'region' => 'mars'], [], 'region'], [['legal_name' => 'X', 'tax_id' => '123'], [], 'tax_id']] as [$profile, $sectors, $field]) {
            try {
                $this->bus()->dispatch(new RegisterCompany($owner->id, $profile, $sectors));
                $this->fail("expected a violation on {$field}");
            } catch (RuleViolation $e) {
                $this->assertSame($field, $e->field());
            }
        }
        $this->assertSame(0, DB::table('companies')->count());
    }

    public function test_only_admins_register_for_someone_else_or_with_another_status(): void
    {
        $member = $this->voter('Member');
        $other = $this->voter('Other');

        try {
            $this->bus()->dispatch(new RegisterCompany($member->id, ['legal_name' => 'X'], [], $other->id));
            $this->fail('expected 403');
        } catch (RuleViolation $e) {
            $this->assertSame(403, $e->status());
        }

        $id = $this->bus()->dispatch(new RegisterCompany($this->admin()->id, ['legal_name' => 'X'], [], $other->id, 'prospect'));
        $this->assertSame($id, $this->app->make(CurrentCompany::class)->idFor($other->id));
    }

    public function test_profile_updates_follow_the_role_matrix(): void
    {
        $owner = $this->voter('Owner');
        $staff = $this->voter('Staff');
        $outsider = $this->voter('Outsider');
        $company = $this->companyFor($owner);
        $this->bus()->dispatch(new AddCompanyMember($company->id, $owner->id, $staff->email, 'staff'));
        $this->captureOutbox();

        $this->bus()->dispatch(new UpdateCompanyProfile($company->id, $owner->id, ['trade_name' => 'Acme'], ['ict']));
        $this->assertSame('Acme', $company->fresh()->trade_name);
        $this->assertSame(['company_id' => $company->id, 'member_id' => $owner->id, 'changed' => 'profile'], $this->recordedEvents('companies.company.updated.v1')[0]['payload']);

        foreach ([[$staff, 403], [$outsider, 404]] as [$user, $status]) {
            try {
                $this->bus()->dispatch(new UpdateCompanyProfile($company->id, $user->id, ['trade_name' => 'Hijack']));
                $this->fail('expected '.$status);
            } catch (RuleViolation $e) {
                $this->assertSame($status, $e->status());
            }
        }

        $this->bus()->dispatch(new UpdateCompanyProfile($company->id, $this->admin()->id, ['city' => 'Yaoundé']));
        $this->assertSame('Yaoundé', $company->fresh()->city);
    }

    public function test_an_unchanged_save_records_no_event(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $this->captureOutbox();

        $this->bus()->dispatch(new UpdateCompanyProfile($company->id, $owner->id, ['city' => 'Douala'], ['agriculture']));

        $this->assertSame([], $this->recordedEvents());
    }

    public function test_records_are_scoped_to_the_company_and_one_headquarters_is_kept(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $rival = $this->companyFor($this->voter('Rival'), ['legal_name' => 'Rival SA']);

        $hq = $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::BRANCH, $company->id, $owner->id, ['name' => 'Douala HQ', 'is_headquarters' => true]));
        $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::BRANCH, $company->id, $owner->id, ['name' => 'Yaoundé', 'region' => 'centre', 'is_headquarters' => true]));
        $this->assertFalse(CompanyBranch::query()->findOrFail($hq)->is_headquarters);

        $productId = $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::OFFERING, $company->id, $owner->id, ['kind' => 'product', 'name' => 'Cocoa', 'price_from_minor' => 5000, 'currency' => 'xaf']));
        $this->assertSame('XAF', DB::table('company_offerings')->where('id', $productId)->value('currency'));

        try {
            $this->bus()->dispatch(new RemoveCompanyRecord(CompanyRecords::OFFERING, $rival->id, $owner->id, $productId));
            $this->fail('expected 404');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }

        try {
            $this->bus()->dispatch(new SaveCompanyRecord(CompanyRecords::PERSON, $company->id, $owner->id, ['full_name' => 'A', 'role' => 'emperor']));
            $this->fail('expected a validation violation');
        } catch (RuleViolation $e) {
            $this->assertSame('role', $e->field());
        }

        $this->bus()->dispatch(new RemoveCompanyRecord(CompanyRecords::OFFERING, $company->id, $owner->id, $productId));
        $this->assertSame(0, DB::table('company_offerings')->count());
    }

    public function test_documents_go_to_the_private_vault_and_are_reviewed_once(): void
    {
        Storage::fake('local');
        config(['companies.documents_disk' => 'local']);
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $file = UploadedFile::fake()->createWithContent('rccm.pdf', "%PDF-1.4\n%test\n");

        $id = $this->bus()->dispatch(new UploadCompanyDocument($company->id, $owner->id, 'rccm', $file->getRealPath(), 'rccm.pdf', '2026-01-01', '2027-01-01'));
        $document = CompanyDocument::query()->findOrFail($id);
        Storage::disk('local')->assertExists($document->path);
        $this->assertStringStartsWith("companies/{$company->id}/", $document->path);

        $this->expectRuleStatus(403, fn () => $this->bus()->dispatch(new ReviewCompanyDocument($id, $owner->id, true)));
        $admin = $this->admin();
        $this->expectRuleStatus(422, fn () => $this->bus()->dispatch(new ReviewCompanyDocument($id, $admin->id, false, '')));
        $this->bus()->dispatch(new ReviewCompanyDocument($id, $admin->id, true));
        $this->assertSame('accepted', $document->fresh()->status);
        $this->expectRuleStatus(409, fn () => $this->bus()->dispatch(new ReviewCompanyDocument($id, $admin->id, true)));

        $text = UploadedFile::fake()->createWithContent('x.pdf', 'plain text, not a pdf');
        $this->expectRuleStatus(422, fn () => $this->bus()->dispatch(new UploadCompanyDocument($company->id, $owner->id, 'rccm', $text->getRealPath(), 'x.pdf')));
    }

    public function test_members_owner_rules(): void
    {
        $owner = $this->voter('Owner');
        $admin = $this->voter('Co Admin');
        $company = $this->companyFor($owner);

        $this->bus()->dispatch(new AddCompanyMember($company->id, $owner->id, strtoupper($admin->email), 'admin'));
        $this->expectRuleStatus(403, fn () => $this->bus()->dispatch(new AddCompanyMember($company->id, $admin->id, 'x@example.com', 'staff')));
        $this->expectRuleStatus(422, fn () => $this->bus()->dispatch(new AddCompanyMember($company->id, $owner->id, 'nobody@example.com', 'staff')));
        $this->expectRuleStatus(409, fn () => $this->bus()->dispatch(new AddCompanyMember($company->id, $owner->id, $admin->email, 'staff')));
        $this->expectRuleStatus(409, fn () => $this->bus()->dispatch(new RemoveCompanyMember($company->id, $owner->id, $owner->id)));

        $this->bus()->dispatch(new RemoveCompanyMember($company->id, $owner->id, $admin->id));
        $this->assertNull($this->app->make(CurrentCompany::class)->idFor($admin->id));
    }

    public function test_status_changes_are_admin_only_and_follow_transitions(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $admin = $this->admin();

        $this->expectRuleStatus(403, fn () => $this->bus()->dispatch(new ChangeCompanyStatus($company->id, $owner->id, 'suspended')));
        $this->bus()->dispatch(new ChangeCompanyStatus($company->id, $admin->id, 'exited'));
        $this->expectRuleStatus(409, fn () => $this->bus()->dispatch(new ChangeCompanyStatus($company->id, $admin->id, 'active')));
        $this->assertSame('exited', $company->fresh()->status);
    }

    public function test_directory_cards_include_only_listed_companies(): void
    {
        $owner = $this->voter('Owner');
        $company = $this->companyFor($owner);
        $suspended = $this->voter('Suspended');
        $other = $this->companyFor($suspended, ['legal_name' => 'Gone SA']);
        $this->bus()->dispatch(new ChangeCompanyStatus($other->id, $this->admin()->id, 'suspended'));
        $loner = $this->voter('No company');

        $cards = $this->app->make(QueryBus::class)->ask(new CompanyCardsForMembers([$owner->id, $suspended->id, $loner->id]));

        $this->assertSame([$owner->id], array_keys($cards));
        $this->assertSame(['company_id' => $company->id, 'slug' => 'acme-cameroun-sarl', 'name' => 'Acme Cameroun SARL', 'role' => 'owner', 'region' => 'littoral', 'region_name' => 'Littoral', 'sector_slugs' => ['agriculture'], 'logo_url' => null], $cards[$owner->id]);
    }

    private function expectRuleStatus(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail("expected {$status}");
        } catch (RuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());
        }
    }
}
