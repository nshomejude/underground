<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Models\User;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Application\Membership\Queries\ListMembershipTiers;
use Database\Seeders\MembershipTierSeeder;
use Domain\Content\Entities\SiteSetting;
use Domain\Content\Repositories\SiteSettingRepository;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Infrastructure\Fees\MembershipCardIssuer;
use Shared\Certificates\CertificateIssuer;
use Tests\TestCase;

final class MembershipCardDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MembershipTierSeeder::class);
    }

    public function test_the_print_card_is_a_two_page_cr80_pdf(): void
    {
        $pdf = $this->app->make(CertificateIssuer::class)->render('fees.membership-card', [
            'name' => 'Jude Mbarga',
            'company' => 'Opesware Technologies SARL',
            'memberNumber' => 'FECAPME/ENT/2026/000125',
            'tier' => 'Entreprise (PME)',
            'validThrough' => '05/10/2027',
            'joinedOn' => '06 Octobre 2026',
            'validity' => '06 Octobre 2026 – 05 Octobre 2027',
            'publicVerifyUrl' => 'https://fecapme.cm/verify',
            'contact' => ['website' => 'fecapme.cm', 'email' => 'info@fecapme.cm', 'phone' => '+237 6 50 00 00 00', 'address' => 'Bonanjo, Douala'],
        ], str_repeat('A', CertificateIssuer::TOKEN_LENGTH));

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $pdf));
        // 85.6 x 53.98 mm = 242.65 x 153.01 pt
        $this->assertMatchesRegularExpression('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+242\.\d+\s+153\.\d+\s*\]#', $pdf);
    }

    public function test_french_dates_are_capitalised_for_the_card(): void
    {
        $this->assertSame('06 Octobre 2026', MembershipCardIssuer::frenchDate(new \DateTimeImmutable('2026-10-06')));
    }

    public function test_long_company_names_shrink_then_wrap_then_ellipsis(): void
    {
        $this->assertSame(['size' => 8.8, 'lines' => ['Opesware SARL']], MembershipCardIssuer::fitCompany('Opesware SARL'));

        $long = 'Société Camerounaise de Transformation Agro-Industrielle SAR';
        $this->assertSame(60, mb_strlen($long));
        $fit = MembershipCardIssuer::fitCompany($long);

        $this->assertCount(2, $fit['lines']);
        $this->assertStringEndsWith('…', $fit['lines'][1]);
        $this->assertLessThanOrEqual(41.0, max(array_map('mb_strlen', $fit['lines'])) * $fit['size'] * 0.3528 * 0.68);
    }

    public function test_the_card_address_comes_from_site_settings_with_config_fallback(): void
    {
        $repo = $this->app->make(SiteSettingRepository::class);
        $this->assertNull($repo->current()->contactAddress);

        $repo->update(new SiteSetting(...$this->settingArgs($repo->current(), 'Akwa, Douala')));
        $this->assertSame('Akwa, Douala', $repo->current()->contactAddress);
    }

    /** @return array<string, mixed> */
    private function settingArgs(SiteSetting $s, string $address): array
    {
        return [
            'siteName' => $s->siteName, 'siteTagline' => $s->siteTagline, 'contactEmail' => $s->contactEmail,
            'contactPhone' => $s->contactPhone, 'socialLinks' => $s->socialLinks, 'footerNote' => $s->footerNote,
            'metaTitle' => $s->metaTitle, 'metaDescription' => $s->metaDescription, 'ogImageUrl' => $s->ogImageUrl,
            'twitterHandle' => $s->twitterHandle, 'maintenanceMode' => $s->maintenanceMode,
            'maintenanceMessage' => $s->maintenanceMessage, 'publicRegistrationEnabled' => $s->publicRegistrationEnabled,
            'contactAddress' => $address,
        ];
    }

    public function test_an_approved_member_sees_the_card_page_and_downloads_the_pdf(): void
    {
        [$user] = $this->approvedMember();

        $this->actingAs($user)->get(route('account.card'))
            ->assertOk()
            ->assertSee('CARTE DE MEMBRE')
            ->assertSee('CONDITIONS D\'UTILISATION', false)
            ->assertSee(route('account.card.pdf'), false);

        $this->actingAs($user)->get(route('account.card.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($user)->get(route('account.show'))
            ->assertOk()
            ->assertSee(route('account.card'), false);
    }

    public function test_the_card_routes_are_closed_to_non_members(): void
    {
        $this->get(route('account.card'))->assertRedirect();

        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.card'))->assertNotFound();
        $this->actingAs($user)->get(route('account.card.pdf'))->assertNotFound();
    }

    public function test_the_compact_layout_renders_the_dashboard_card_in_french(): void
    {
        [, $application] = $this->approvedMember();
        $this->withHeader('Accept-Language', 'fr'); app()->setLocale('fr');

        $html = Blade::render('<x-membership-card layout="compact" :name="$n" :tier="$t" :member-id="$m" :issued-on="$i" :valid-through="$v" download-url="/dl" fullscreen-url="/fs" />', [
            'n' => 'Opesware Technologies',
            't' => $this->app->make(ListMembershipTiers::class)->bySlug('institutional-partner'),
            'm' => $application->memberId()->value,
            'i' => new \DateTimeImmutable('2024-03-15'),
            'v' => new \DateTimeImmutable('2027-03-15'),
        ]);

        $this->assertStringContainsString('fx-card--compact', $html);
        $this->assertStringContainsString('Télécharger ma carte', $html);
        $this->assertStringContainsString('Voir en plein écran', $html);
        $this->assertStringContainsString("Valide jusqu'au : 15 Mars 2027", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('UNITÉ - TRAVAIL - PATRIE', $html);
    }

    /** @return array{0: User, 1: MembershipApplication} */
    private function approvedMember(): array
    {
        $user = User::factory()->create(['email' => 'card@example.com']);

        $application = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString('institutional-partner'),
            name: 'Jude Mbarga',
            organisation: 'Opesware Technologies',
            email: EmailAddress::fromString('card@example.com'),
            phone: null,
            country: 'Cameroon',
            statement: 'Requesting membership for our SME in the Littoral region of Cameroon.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);

        return [$user, ($this->app->make(ApproveMembershipApplication::class))($application)];
    }
}
