<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use App\Models\MembershipCertificate;
use App\Models\User;
use App\Services\Certificates\MembershipCertificateSheet;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MembershipCertificateVariantsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string}> slug, variant, category plate text */
    public static function tiers(): array
    {
        return [
            'micro-small-enterprise' => ['micro-small-enterprise', 'micro', 'MICRO / PETITE ENTREPRISE'],
            'startup' => ['startup', 'startup', 'START-UP'],
            'standard-company' => ['standard-company', 'standard', 'MEMBRE ENTREPRISE'],
            'cooperative-association' => ['cooperative-association', 'cooperative', 'COOPÉRATIVE / ASSOCIATION'],
            'institutional-partner' => ['institutional-partner', 'institutional', 'PARTENAIRE INSTITUTIONNEL / CORPORATE'],
            'honorary-special' => ['honorary-special', 'honorary', 'HONORARY / SPECIAL MEMBER'],
            'legacy corporate-affiliate' => ['corporate-affiliate', 'standard', 'MEMBRE ENTREPRISE'],
            'legacy sovereign-partner' => ['sovereign-partner', 'institutional', 'PARTENAIRE INSTITUTIONNEL / CORPORATE'],
            'legacy principal-circle' => ['principal-circle', 'honorary', 'HONORARY / SPECIAL MEMBER'],
        ];
    }

    private function member(string $slug, string $email): User
    {
        MembershipTierRecord::query()->firstOrCreate(['slug' => $slug], ['name' => ucwords(str_replace('-', ' ', $slug)), 'audience' => 'Members.', 'icon' => 'building-2', 'position' => 1]);
        $user = User::factory()->create(['email' => $email]);

        $application = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString($slug),
            name: 'Jude Nshome',
            organisation: 'Africa Timber Hub SARL',
            email: EmailAddress::fromString($email),
            phone: null,
            country: 'Cameroon',
            statement: 'We would like to join the federation as a member company.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        ($this->app->make(ApproveMembershipApplication::class))($application);

        return $user;
    }

    #[DataProvider('tiers')]
    public function test_each_tier_renders_its_design_variant(string $slug, string $variant, string $plate): void
    {
        $this->assertSame($variant, MembershipCertificateSheet::variantFor($slug));

        $user = $this->member($slug, $slug.'@example.com');

        $html = $this->actingAs($user)->get(route('account.certificate'));
        $html->assertOk();
        $html->assertSee('fxc-v-'.$variant, false);
        $html->assertSee($plate);
        $html->assertSee('AFRICA TIMBER HUB SARL');
        $html->assertSee('Scan to verify', false);

        $pdf = $this->actingAs($user)->get(route('account.certificate.pdf'));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertSame(hash('sha256', (string) $pdf->getContent()), $pdf->headers->get('X-Content-SHA256'));
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));

        if (($dir = getenv('FXC_DUMP_DIR')) !== false && $dir !== '') {
            file_put_contents($dir.'/'.$slug.'.pdf', (string) $pdf->getContent());
        }
    }

    public function test_unknown_tiers_fall_back_to_the_standard_variant(): void
    {
        $this->assertSame('standard', MembershipCertificateSheet::variantFor('something-new'));
    }

    public function test_company_facts_print_with_the_niu_masked_to_its_last_four(): void
    {
        $user = $this->member('standard-company', 'facts@example.com');
        $companyId = DB::table('companies')->insertGetId([
            'slug' => 'africa-timber-hub', 'legal_name' => 'Africa Timber Hub SARL', 'registration_number' => 'RC/DLA/2019/B/23456',
            'tax_id' => 'M091234567890Z', 'tax_id_last4' => '890Z', 'city' => 'Douala', 'region' => 'littoral', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('company_members')->insert(['company_id' => $companyId, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('company_people')->insert(['company_id' => $companyId, 'full_name' => 'Jude Nshome', 'role' => 'ceo', 'title' => 'Gérant', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($user)->get(route('account.certificate'));

        $response->assertOk();
        $response->assertSee('RC/DLA/2019/B/23456');
        $response->assertSee('890Z');
        $response->assertDontSee('M091234567890Z');
        $response->assertSee('DOUALA, LITTORAL');
        $response->assertSee('GÉRANT');
        $certificate = MembershipCertificate::query()->firstOrFail();
        $response->assertSee($certificate->serial);
    }

    public function test_the_pdf_is_stored_signed_and_reissued_when_printed_facts_change(): void
    {
        Storage::fake('local');
        config(['certificates.disk' => 'local', 'certificates.signing_key' => 'test-key']);
        $user = $this->member('standard-company', 'store@example.com');

        $first = $this->actingAs($user)->get(route('account.certificate.pdf'))->assertOk();
        $certificate = MembershipCertificate::query()->firstOrFail();
        $this->assertNotNull($certificate->pdf_path);
        Storage::disk('local')->assertExists((string) $certificate->pdf_path);
        $this->assertSame(hash('sha256', (string) $first->getContent()), $certificate->pdf_sha256);
        $this->assertSame(hash_hmac('sha256', (string) $certificate->pdf_sha256, 'test-key'), $certificate->pdf_signature);

        $again = $this->actingAs($user)->get(route('account.certificate.pdf'));
        $this->assertSame($first->getContent(), $again->getContent());

        config(['certificates.place' => 'Douala']);
        $this->actingAs($user)->get(route('account.certificate.pdf'))->assertOk();
        $reissued = $certificate->fresh();
        $this->assertNotSame($certificate->pdf_path, $reissued?->pdf_path);
        $this->assertSame($certificate->verify_token, $reissued?->verify_token);
    }

    public function test_the_pdf_is_private_to_its_member(): void
    {
        $this->member('standard-company', 'owner@example.com');

        $this->get(route('account.certificate.pdf'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['email' => 'other@example.com']))->get(route('account.certificate.pdf'))->assertNotFound();
    }

    public function test_the_preview_chrome_speaks_french(): void
    {
        $user = $this->member('standard-company', 'fr@example.com');
        // The SetLocale middleware decides per request, so ask for French like a visitor would.
        $this->actingAs($user)->get(route('account.certificate', ['lang' => 'fr']))
            ->assertOk()
            ->assertSee('Télécharger le PDF')
            ->assertSee("Certificat d'adhésion");
    }
}
