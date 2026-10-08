<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\MembershipTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;
use Tests\TestCase;

final class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(bool $finance = false): User
    {
        return User::factory()->create(['is_admin' => true, 'is_finance' => $finance]);
    }

    private function pendingApplication(string $reference): void
    {
        if (MembershipTierRecord::query()->doesntExist()) {
            $this->seed(MembershipTierSeeder::class);
        }
        $tier = MembershipTierRecord::query()->firstOrFail();

        MembershipApplicationRecord::query()->create([
            'reference' => $reference, 'tier_id' => $tier->id, 'applicant_name' => 'Awa Ndzi',
            'organisation' => 'Innovafrik SARL', 'email' => strtolower($reference).'@example.test',
            'statement' => 'Hello', 'status' => 'submitted', 'submitted_at' => now(),
        ]);
    }

    public function test_dashboard_renders_the_fecapme_shell_and_panels(): void
    {
        $this->actingAs($this->admin())->get(route('admin.index'))
            ->assertOk()
            ->assertSee('fx-admin-sidebar', false)
            ->assertSee('images/brand/fecapme-emblem-128.webp', false)
            ->assertSee('Member growth')
            ->assertSee('Applications by status')
            ->assertSee('Members by region')
            ->assertSee('Recent Applications')
            ->assertSee('System activity');
    }

    public function test_pending_applications_show_as_sidebar_badge_and_in_recent_table(): void
    {
        $this->pendingApplication('FEC-APP-0001');
        $this->pendingApplication('FEC-APP-0002');

        $this->actingAs($this->admin())->get(route('admin.index'))
            ->assertOk()
            ->assertSee('<span class="fx-admin-nav__badge">2</span>', false)
            ->assertSee('FEC-APP-0002')
            ->assertSee('Innovafrik SARL');
    }

    public function test_dashboard_is_translated_in_french(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');

        $this->actingAs($this->admin())->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Tableau de bord')
            ->assertSee('Évolution des membres')
            ->assertSee('Applications par statut')
            ->assertSee('Membres par région')
            ->assertSee('Demandes de contact');
    }

    public function test_finance_kpi_and_links_stay_gated(): void
    {
        $this->actingAs($this->admin(false))->get(route('admin.index'))
            ->assertOk()
            ->assertDontSee('href="'.route('admin.finance.dashboard').'"', false);

        $this->actingAs($this->admin(true))->get(route('admin.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.finance.dashboard').'"', false);
    }

    public function test_other_admin_pages_use_the_shell(): void
    {
        $admin = $this->admin();

        foreach (['admin.applications.index', 'admin.users.index', 'admin.events.index', 'admin.settings.edit'] as $name) {
            $this->actingAs($admin)->get(route($name))->assertOk()->assertSee('fx-admin-topbar', false);
        }
    }
}
