<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\MemberNoticeNotification;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Database\Seeders\MembershipTierSeeder;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Tests\TestCase;

final class MemberAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $memberUser;

    private string $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MembershipTierSeeder::class);

        $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Staff Admin']);
        $this->admin->forceFill(['is_finance' => true])->save();
        $this->memberUser = User::factory()->create(['email' => 'owner@nkodo.example', 'name' => 'Amina Nkodo']);

        $application = $this->approvedApplication('owner@nkodo.example');
        $this->ref = $application->reference->value;

        $company = Company::query()->create([
            'slug' => 'nkodo-agro', 'legal_name' => 'Nkodo Agro-Industries SARL', 'trade_name' => 'Nkodo Agro',
            'registration_number' => 'RC/DLA/2024/B/1245', 'region' => 'littoral', 'city' => 'Douala', 'status' => 'active',
        ]);
        DB::table('company_members')->insert(['company_id' => $company->id, 'user_id' => $this->memberUser->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('company_people')->insert(['company_id' => $company->id, 'full_name' => 'Amina Nkodo', 'role' => 'ceo', 'title' => 'Managing Director', 'email' => 'amina@nkodo.example', 'is_public' => true, 'position' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function approvedApplication(string $email): MembershipApplication
    {
        $application = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString('standard-company'),
            name: 'Amina Nkodo',
            organisation: 'Nkodo Agro',
            email: EmailAddress::fromString($email),
            phone: '+237 677 000 000',
            country: 'Cameroon',
            statement: 'We process cassava and maize in Douala and want to join the federation.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);

        return ($this->app->make(ApproveMembershipApplication::class))($application);
    }

    private function url(string $suffix = ''): string
    {
        return '/admin/members/'.$this->ref.$suffix;
    }

    public function test_overview_renders_header_strip_and_cards_for_an_admin(): void
    {
        $this->actingAs($this->admin)->get($this->url())
            ->assertOk()
            ->assertSee('Nkodo Agro')
            ->assertSee('Active Member')
            ->assertSee('Littoral')
            ->assertSee('Douala')
            ->assertSee('Member Information')
            ->assertSee('Company Snapshot')
            ->assertSee('Managing Director')
            ->assertSee('Membership Timeline')
            ->assertSee('Membership Health')
            ->assertSee('Danger Zone')
            ->assertSee('Audit Information');
    }

    public function test_every_tab_renders(): void
    {
        foreach (['membership', 'company', 'representatives', 'documents', 'certificates', 'cards', 'payments', 'programmes', 'communications', 'activity', 'audit'] as $tab) {
            $this->actingAs($this->admin)->get($this->url('?tab='.$tab))->assertOk()->assertSee('fx-am-tab is-active', false);
        }

        // Unknown tab falls back to the overview.
        $this->actingAs($this->admin)->get($this->url('?tab=nope'))->assertOk()->assertSee('Member Information');
    }

    public function test_index_lists_members_and_links_to_the_record(): void
    {
        $this->actingAs($this->admin)->get('/admin/members?q=nkodo')
            ->assertOk()->assertSee($this->url(), false);
    }

    public function test_non_admins_and_guests_are_refused_and_pending_applications_are_not_members(): void
    {
        $this->get($this->url())->assertRedirect('/login');
        $this->actingAs($this->memberUser)->get($this->url())->assertForbidden();
        $this->actingAs($this->memberUser)->post($this->url('/standing'), ['standing' => 'suspended', 'reason' => 'nope nope', 'confirm' => $this->ref])->assertForbidden();

        $pending = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString('standard-company'), name: 'Pending Person', organisation: null,
            email: EmailAddress::fromString('pending@example.com'), phone: null, country: null,
            statement: 'Requesting consideration for membership of the federation, thank you.',
        ));
        $this->actingAs($this->admin)->get('/admin/members/'.$pending->reference->value)->assertNotFound();
    }

    public function test_suspend_requires_reason_and_typed_confirmation_then_is_audited(): void
    {
        $this->actingAs($this->admin)->from($this->url())
            ->post($this->url('/standing'), ['standing' => 'suspended', 'reason' => 'Unpaid dues for two years'])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->from($this->url())
            ->post($this->url('/standing'), ['standing' => 'suspended', 'confirm' => $this->ref])
            ->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'standing' => 'active']);

        $this->actingAs($this->admin)->from($this->url())
            ->post($this->url('/standing'), ['standing' => 'suspended', 'reason' => 'Unpaid dues for two years', 'confirm' => $this->ref])
            ->assertRedirect($this->url())->assertSessionHas('status');

        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'standing' => 'suspended', 'standing_reason' => 'Unpaid dues for two years']);
        $this->assertDatabaseHas('outbox_events', ['type' => 'membership.member.standing_changed.v1', 'aggregate_id' => $this->ref, 'actor_id' => (string) $this->admin->id]);
        $this->assertDatabaseHas('audit_logs', ['command' => 'Application\Membership\Commands\ChangeMemberStanding', 'actor_id' => (string) $this->admin->id, 'outcome' => 'succeeded']);

        // Reinstating needs a reason but no typed confirmation.
        $this->actingAs($this->admin)->post($this->url('/standing'), ['standing' => 'active', 'reason' => 'Dues settled in full'])->assertSessionHas('status');
        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'standing' => 'active']);
    }

    public function test_revoke_revokes_certificates_and_archive_is_final(): void
    {
        $this->actingAs($this->admin)->post($this->url('/certificate'))->assertSessionHas('status');
        $this->assertDatabaseHas('membership_certificates', ['application_reference' => $this->ref, 'revoked_at' => null]);

        $this->actingAs($this->admin)->post($this->url('/standing'), ['standing' => 'revoked', 'reason' => 'Fraudulent registration documents', 'confirm' => $this->ref])->assertSessionHas('status');
        $this->assertNotNull(DB::table('membership_certificates')->where('application_reference', $this->ref)->value('revoked_at'));

        $this->actingAs($this->admin)->post($this->url('/standing'), ['standing' => 'archived', 'reason' => 'Closing the record', 'confirm' => $this->ref])->assertSessionHas('status');
        $this->actingAs($this->admin)->from($this->url())->post($this->url('/standing'), ['standing' => 'active', 'reason' => 'Trying to undo'])->assertSessionHasErrors('standing');
        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'standing' => 'archived']);
    }

    public function test_change_category_uses_the_existing_tier_assignment_and_is_audited(): void
    {
        $this->actingAs($this->admin)->post($this->url('/category'), ['tier' => 'institutional-partner'])->assertSessionHas('status');

        $tierId = DB::table('membership_tiers')->where('slug', 'institutional-partner')->value('id');
        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'tier_id' => $tierId]);
        $this->assertDatabaseHas('outbox_events', ['type' => 'membership.member.category_changed.v1', 'aggregate_id' => $this->ref]);
        $this->assertDatabaseHas('audit_logs', ['command' => 'Application\Membership\Commands\ChangeMemberCategory']);
    }

    public function test_note_manager_and_notice_actions(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->post($this->url('/notes'), ['body' => 'Called the director about the AGM.'])->assertSessionHas('status');
        $this->assertDatabaseHas('member_notes', ['author_id' => $this->admin->id, 'body' => 'Called the director about the AGM.']);

        $this->actingAs($this->admin)->post($this->url('/manager'), ['manager_id' => $this->admin->id])->assertSessionHas('status');
        $this->assertDatabaseHas('membership_applications', ['reference' => $this->ref, 'account_manager_id' => $this->admin->id]);
        $this->actingAs($this->admin)->from($this->url())->post($this->url('/manager'), ['manager_id' => $this->memberUser->id])->assertSessionHasErrors('manager_id');

        $this->actingAs($this->admin)->post($this->url('/notice'), ['subject' => 'AGM 2026', 'body' => 'The AGM takes place on 12 December.'])->assertSessionHas('status');
        Notification::assertSentTo($this->memberUser, MemberNoticeNotification::class, fn (MemberNoticeNotification $n): bool => $n->subject === 'AGM 2026');

        foreach (['AddMemberNote', 'AssignAccountManager', 'SendMemberNotice'] as $command) {
            $this->assertDatabaseHas('audit_logs', ['command' => 'Application\Membership\Commands\\'.$command, 'actor_id' => (string) $this->admin->id]);
        }

        $this->actingAs($this->admin)->get($this->url())->assertSee('Staff Admin');
        $this->actingAs($this->admin)->get($this->url('?tab=membership'))->assertSee('Called the director about the AGM.');
    }

    public function test_renew_issues_this_years_dues_invoice_for_the_member_only_and_needs_finance(): void
    {
        DuesScheduleRecord::query()->create([
            'tier_slug' => 'standard-company', 'year' => (int) now()->format('Y'), 'amount_minor' => 50_000,
            'currency' => 'XAF', 'due_date' => now()->addMonth()->toDateString(), 'grace_days' => 30,
        ]);
        $other = User::factory()->create(['email' => 'other@example.com']);
        $this->approvedApplication('other@example.com');

        $plainAdmin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($plainAdmin)->post($this->url('/renew'))->assertForbidden();

        $this->actingAs($this->admin)->post($this->url('/renew'))->assertSessionHas('status');
        $this->assertDatabaseHas('dues_invoices', ['user_id' => $this->memberUser->id, 'year' => (int) now()->format('Y')]);
        $this->assertDatabaseMissing('dues_invoices', ['user_id' => $other->id]);
        $this->assertDatabaseHas('audit_logs', ['command' => 'Application\Dues\Commands\IssueDuesInvoices']);

        // Second click: already invoiced, nothing issued.
        $this->actingAs($this->admin)->post($this->url('/renew'))->assertSessionHas('error');
        $this->assertSame(1, DB::table('dues_invoices')->where('user_id', $this->memberUser->id)->count());
    }

    public function test_card_pdf_downloads_for_active_members(): void
    {
        $this->actingAs($this->admin)->get($this->url('/card.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_page_renders_in_french(): void
    {
        $this->actingAs($this->admin)->get($this->url('?lang=fr'))
            ->assertOk()
            ->assertSee('Informations du membre')
            ->assertSee('Membre actif')
            ->assertSee('Zone sensible');
    }

    public function test_layout_shows_quick_create_and_alerts(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Quick create')->assertSee(route('admin.insights.create'), false)->assertSee('Alerts');
    }
}
