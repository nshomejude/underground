<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Models\MembershipCertificate;
use App\Models\User;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Database\Seeders\FeeCatalogueSeeder;
use Database\Seeders\MembershipPlanSeeder;
use Database\Seeders\MembershipTierSeeder;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Tests\TestCase;

/** Client decision: FECAPME's six membership categories, each with its own certificate type. */
final class FecapmeMembershipTiersTest extends TestCase
{
    use RefreshDatabase;

    private const TIERS = [
        'micro-small-enterprise' => [1, 'Micro/Small Enterprise Membership Certificate', true],
        'startup' => [1, 'Startup Membership Certificate', true],
        'standard-company' => [2, 'Standard Company Membership Certificate', true],
        'cooperative-association' => [2, 'Cooperative/Association Membership Certificate', true],
        'institutional-partner' => [3, 'Institutional/Corporate Partner Membership Certificate', true],
        'honorary-special' => [3, 'Honorary/Special Membership Certificate', false],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MembershipTierSeeder::class);
    }

    private function application(string $tier, string $email = 'member@example.com'): MembershipApplication
    {
        return ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString($tier),
            name: 'Esther Ndjock',
            organisation: 'Atelier Ndjock',
            email: EmailAddress::fromString($email),
            phone: null,
            country: 'Cameroon',
            statement: 'We would like to join the federation to grow our business network across the region.',
        ));
    }

    public function test_six_tiers_exist_in_order_with_ranks_certificate_titles_and_self_apply(): void
    {
        $rows = DB::table('membership_tiers')->orderBy('position')->get();

        $this->assertSame(array_keys(self::TIERS), $rows->pluck('slug')->all());

        foreach ($rows as $row) {
            [$rank, $title, $selfApply] = self::TIERS[$row->slug];
            $this->assertSame($rank, (int) config('network.tier_ranks.'.$row->slug));
            $this->assertSame($title, $row->certificate_title);
            $this->assertSame($selfApply, (bool) $row->self_apply);
        }
    }

    public function test_public_pages_list_the_five_self_apply_tiers_and_hide_honorary(): void
    {
        $this->get('/membership')->assertOk()
            ->assertSee('Micro/Small Enterprise', false)->assertSee('Startup')->assertSee('Standard Company')
            ->assertSee('Cooperative/Association', false)->assertSee('Institutional/Corporate Partner', false)
            ->assertDontSee('Honorary');

        $this->get('/membership/cards')->assertOk()->assertDontSee('Honorary');

        $slugs = array_column($this->getJson('/api/v1/membership/tiers')->assertOk()->json('data'), 'slug');
        $this->assertCount(5, $slugs);
        $this->assertNotContains('honorary-special', $slugs);
    }

    public function test_honorary_cannot_be_applied_for(): void
    {
        $this->get('/membership/apply/honorary-special')->assertNotFound();
        $this->post('/membership/apply/honorary-special', [
            'applicant_name' => 'X Y', 'email' => 'x@example.com',
            'statement' => str_repeat('A genuine statement of interest. ', 3),
        ])->assertNotFound();
        $this->get('/membership/apply/startup')->assertOk();

        $this->expectException(DomainException::class);
        $this->application('honorary-special');
    }

    public function test_admin_can_assign_honorary_when_approving_and_change_it_later(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $application = $this->application('standard-company');
        $ref = $application->reference->value;

        $this->actingAs($admin)->post(route('admin.applications.approve', $ref), ['tier' => 'honorary-special'])->assertRedirect();

        $record = MembershipApplicationRecord::query()->where('reference', $ref)->firstOrFail();
        $this->assertSame('approved', $record->status);
        $this->assertSame('honorary-special', DB::table('membership_tiers')->where('id', $record->tier_id)->value('slug'));

        $this->actingAs($admin)->post(route('admin.applications.tier', $ref), ['tier' => 'startup'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('startup', DB::table('membership_tiers')->where('id', $record->fresh()->tier_id)->value('slug'));

        $this->actingAs($admin)->get(route('admin.applications.show', $ref))->assertOk()->assertSee('Honorary/Special (admin-assigned)', false);
    }

    public function test_the_certificate_and_verify_page_show_the_tier_certificate_title(): void
    {
        $user = User::factory()->create(['email' => 'coop@example.com']);
        $application = $this->application('cooperative-association', 'coop@example.com');
        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        ($this->app->make(ApproveMembershipApplication::class))($application);

        $this->actingAs($user)->get(route('account.certificate'))->assertOk()
            ->assertSee('COOPERATIVE/ASSOCIATION MEMBERSHIP CERTIFICATE', false);

        $token = MembershipCertificate::query()->firstOrFail()->verify_token;
        $this->get('/verify/'.$token)->assertOk()->assertSee('Cooperative/Association Membership Certificate', false);
    }

    public function test_every_tier_defaults_to_10000_registration_and_50000_membership_fcfa(): void
    {
        $this->seed(MembershipPlanSeeder::class);
        $this->seed(FeeCatalogueSeeder::class);

        foreach (array_keys(self::TIERS) as $slug) {
            $this->assertSame(10000, (int) DB::table('tier_fees')->where('tier_slug', $slug)->value('registration_fee_minor'), $slug);
            $this->assertSame(50000, (int) DB::table('dues_schedules')->where(['tier_slug' => $slug, 'year' => (int) now()->year])->value('amount_minor'), $slug);
            $this->assertTrue(DB::table('membership_plans')->where('tier_slug', $slug)->exists(), $slug);
        }

        $this->get('/membership/plans')->assertOk()->assertSee('Cooperative/Association', false)->assertSee('50 000', false);
    }
}
