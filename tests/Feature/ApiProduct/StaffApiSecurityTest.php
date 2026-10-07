<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use App\Models\User;
use Application\ApiProduct\Commands\CreateApiKey;
use Application\Benefits\Commands\ClaimBenefit;
use Application\Payments\Commands\InitiatePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;
use Infrastructure\ApiProduct\Webhooks\StoredEvent;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;
use Shared\Api\ScopePolicy;
use Shared\Api\StaffApiGuard;
use Shared\Bus\CommandBus;
use Tests\Feature\Network\NetworkTestCase;

/**
 * Security audit H1 / H2 and the staff-scope catalogue: staff powers over the API need a
 * staff scope, an admin with 2FA (or the scope's partner/operator gate) at issue and request
 * time; webhooks fail closed on events without an owner.
 */
final class StaffApiSecurityTest extends NetworkTestCase
{
    private const STAFF_SCOPES = ['projects:write', 'fees:write', 'benefits:redeem', 'accounting:read', 'accounting:write', 'revenue_share:read', 'revenue_share:write'];

    private function staff(bool $twoFactor = true, bool $finance = true, bool $member = true): User
    {
        $user = $member ? $this->listed('Staff Member') : User::factory()->create();
        $user->forceFill(['is_admin' => true, 'is_finance' => $finance] + ($twoFactor
            ? ['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()]
            : ['two_factor_secret' => null, 'two_factor_confirmed_at' => null]))->save();

        return $user->fresh();
    }

    /** @return array<string, string> */
    private function bearer(User $user, array $abilities): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('k', $abilities)->plainTextToken];
    }

    public function test_staff_scopes_are_not_in_the_member_catalogue_or_any_tier(): void
    {
        $top = $this->listed('Top', 'institutional-partner');
        $allowed = $this->app->make(ScopePolicy::class)->allowedFor($top);

        foreach (self::STAFF_SCOPES as $scope) {
            $this->assertTrue(StaffApiGuard::isStaffScope($scope), $scope);
            $this->assertArrayNotHasKey($scope, (array) config('api.scopes'), $scope);
            $this->assertNotContains($scope, $allowed, $scope);
        }

        try {
            $this->app->make(CommandBus::class)->dispatch(new CreateApiKey($top->id, 'sneaky', ['projects:read', 'projects:write']));
            $this->fail('a member key cannot carry a staff scope');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('projects:write', $e->getMessage());
        }
        $this->assertSame(0, $top->tokens()->count());
    }

    public function test_issuing_a_staff_key_needs_admin_two_factor(): void
    {
        config(['auth.require_admin_two_factor' => true]);
        $policy = $this->app->make(ScopePolicy::class);

        $this->assertNotContains('fees:write', $policy->allowedFor($this->staff(twoFactor: false)));

        $staff = $this->staff();
        $this->assertContains('fees:write', $policy->allowedFor($staff));
        $this->assertContains('accounting:read', $policy->allowedFor($staff));
        $this->app->make(CommandBus::class)->dispatch(new CreateApiKey($staff->id, 'staff key', ['fees:write']));
        $this->assertSame(['fees:write'], $staff->tokens()->first()->abilities);

        // Finance scopes need the finance flag too.
        $this->assertNotContains('accounting:read', $policy->allowedFor($this->staff(finance: false)));
    }

    public function test_staff_routes_refuse_keys_whose_owner_lost_two_factor_or_that_carry_star(): void
    {
        config(['auth.require_admin_two_factor' => true]);
        $staff = $this->staff();
        $key = $this->bearer($staff, self::STAFF_SCOPES);

        $this->getJson('/api/v1/admin/fees', $key)->assertOk();
        $this->getJson('/api/v1/accounting/accounts', $key)->assertOk();
        $this->getJson('/api/v1/revenue-share/summary', $key)->assertOk();

        // 2FA switched off: the same key loses every staff power immediately.
        $staff->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->getJson('/api/v1/admin/fees', $key)->assertForbidden();
        $this->getJson('/api/v1/accounting/accounts', $key)->assertForbidden();
        $this->getJson('/api/v1/revenue-share/summary', $key)->assertForbidden();
        $this->patchJson('/api/v1/projects/1/funding', [], $key)->assertForbidden();

        // Sanctum's default '*' ability is never a staff scope.
        $star = $this->bearer($this->staff(), ['*']);
        $this->getJson('/api/v1/admin/fees', $star)->assertForbidden()->assertJsonPath('required_scope', 'fees:write');
        $this->getJson('/api/v1/accounting/accounts', $star)->assertForbidden();
    }

    public function test_handlers_reached_by_the_api_require_two_factor_for_staff_views(): void
    {
        config(['auth.require_admin_two_factor' => true, 'payments.default' => 'fake', 'payments.channels' => ['mtn_momo' => null, 'orange_money' => null]]);
        $payer = $this->listed('Payer');
        $this->actingAs($payer);
        $intent = $this->app->make(CommandBus::class)->dispatch(new InitiatePayment(
            purpose: 'donation', payableType: 'donation', payableId: (string) $payer->id, payerUserId: $payer->id,
            amountMinor: 5000, currency: 'XAF', channel: null, msisdn: '677123456', idempotencyKey: 'sec-1', description: 'Gift',
        ));

        $noTwoFactor = $this->staff(twoFactor: false);
        $this->getJson('/api/v1/payments/'.$intent, $this->bearer($noTwoFactor, ['payments:read']))->assertNotFound();
        $this->getJson('/api/v1/analytics/company-growth?group_by=company', $this->bearer($noTwoFactor, ['financials:read']))->assertForbidden();

        $withTwoFactor = $this->staff();
        $this->getJson('/api/v1/payments/'.$intent, $this->bearer($withTwoFactor, ['payments:read']))->assertOk();
        $this->getJson('/api/v1/analytics/company-growth?group_by=company', $this->bearer($withTwoFactor, ['financials:read']))->assertOk();
    }

    public function test_benefit_partner_operators_hold_benefits_redeem_without_being_members(): void
    {
        $clerk = User::factory()->create();
        $partner = BenefitPartner::query()->create(['name' => 'Counter', 'slug' => 'counter', 'user_id' => $clerk->id, 'is_active' => true]);
        $benefit = Benefit::query()->create([
            'partner_id' => $partner->id, 'title' => 'Discount', 'slug' => 'discount', 'category' => 'x', 'summary' => 'x',
            'kind' => 'access', 'currency' => 'XAF', 'min_tier_rank' => 1, 'status' => 'published',
        ]);
        $member = $this->listed('Holder', 'micro-small-enterprise');
        $this->actingAs($member);
        $this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($benefit->id, $member->id));
        $code = (string) DB::table('benefit_vouchers')->value('code');

        $this->assertContains('benefits:redeem', $this->app->make(ScopePolicy::class)->allowedFor($clerk));
        $this->assertNotContains('benefits:redeem', $this->app->make(ScopePolicy::class)->allowedFor($member));

        $this->postJson('/api/v1/vouchers/redeem', ['code' => $code], $this->bearer($member, ['benefits:redeem']))->assertForbidden();
        $this->postJson('/api/v1/vouchers/redeem', ['code' => $code], $this->bearer($clerk, ['benefits:redeem']))->assertSuccessful();
        $this->assertSame('redeemed', DB::table('benefit_vouchers')->value('status'));
    }

    public function test_the_single_finance_gate_needs_admin_and_the_finance_flag(): void
    {
        $this->assertFalse(Gate::forUser(User::factory()->create(['is_admin' => true, 'is_finance' => false]))->allows('finance'));
        $this->assertFalse(Gate::forUser(User::factory()->create(['is_admin' => false, 'is_finance' => true]))->allows('finance'));
        $this->assertTrue(Gate::forUser(User::factory()->create(['is_admin' => true, 'is_finance' => true]))->allows('finance'));

        // Defined once, by the Payments context; no other provider redefines or wraps it.
        $definitions = 0;
        foreach (['src/Infrastructure', 'src/Application', 'app'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir)));
            foreach ($files as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                    $definitions += substr_count((string) file_get_contents($file->getPathname()), "Gate::define('finance'");
                }
            }
        }
        $this->assertSame(1, $definitions);
    }

    public function test_webhooks_fail_closed_for_events_without_an_owner(): void
    {
        $entitlement = $this->app->make(EventEntitlement::class);
        $reader = $this->listed('Reader', 'institutional-partner');
        $owner = $this->listed('Owner', 'institutional-partner');

        $ownerless = new StoredEvent('u-1', 'companies.financials.submitted.v1', ['company_id' => 3, 'member_id' => null, 'revenue_minor' => 1], now()->toIso8601String());
        $this->assertFalse($entitlement->allows($reader, $ownerless));

        $owned = new StoredEvent('u-2', 'companies.financials.submitted.v1', ['company_id' => 3, 'member_id' => $owner->id, 'revenue_minor' => 1], now()->toIso8601String());
        $this->assertTrue($entitlement->allows($owner, $owned));
        $this->assertFalse($entitlement->allows($reader, $owned));

        $public = new StoredEvent('u-3', 'petitions.petition.closed.v1', ['petition_id' => '9', 'signatures' => 120, 'outcome' => 'goal_met'], now()->toIso8601String());
        $this->assertContains('petitions.petition.closed.v1', (array) config('api.webhooks.public_events'));
        $this->assertTrue($entitlement->allows($reader, $public));
    }
}
