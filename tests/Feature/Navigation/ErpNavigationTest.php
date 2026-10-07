<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ErpNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_admin_sees_every_erp_admin_section(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_finance' => true]);

        $response = $this->actingAs($admin)->get(route('admin.index'))->assertOk();

        foreach ([
            'admin.payments.index', 'admin.payments.reconciliation', 'admin.dues.index', 'admin.plans.index',
            'admin.companies.index', 'admin.investments.index', 'admin.financials.index', 'admin.proposals.index',
            'admin.petitions.index', 'admin.benefits.index', 'admin.benefit-partners.index', 'admin.benefits.report',
            'admin.benefits.redeem', 'admin.analytics.index', 'admin.network.analytics', 'admin.projects.index',
            'admin.finance.dashboard', 'admin.finance.revenue-share.index',
        ] as $name) {
            $response->assertSee('href="'.route($name).'"', false);
        }
    }

    public function test_finance_links_are_hidden_from_admins_without_the_finance_flag(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_finance' => false]);

        $response = $this->actingAs($admin)->get(route('admin.index'))->assertOk();

        $response->assertSee('href="'.route('admin.dues.index').'"', false);
        $response->assertDontSee('href="'.route('admin.payments.index').'"', false);
        $response->assertDontSee('href="'.route('admin.finance.dashboard').'"', false);
        $response->assertDontSee('href="'.route('operator.revenue-share.index').'"', false);
    }

    public function test_member_menu_only_links_pages_the_member_may_open(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('account.show'))->assertOk();

        $response->assertSee('href="'.route('account.dues.index').'"', false);
        $response->assertSee('href="'.route('account.payments').'"', false);
        $response->assertSee('href="'.route('petitions.index').'"', false);
        // Approved-member pages would bounce this unapproved user, so they are not linked.
        $response->assertDontSee('href="'.route('proposals.index').'"', false);
        $response->assertDontSee('href="'.route('deals.index').'"', false);
    }
}
