<?php

declare(strict_types=1);

namespace Tests\Feature\Benefits;

use App\Models\User;
use Application\Benefits\Commands\ClaimBenefit;
use Domain\Benefits\BenefitStatus;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Infrastructure\Benefits\Models\Voucher;
use Infrastructure\Benefits\VoucherResolver;
use Shared\Bus\CommandBus;
use Shared\Verification\VerifiableResolver;

final class BenefitsApiTest extends BenefitsTestCase
{
    public function test_every_benefits_route_needs_a_key_a_scope_and_the_tier_limiter(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^api/v1/(benefits|vouchers)#', $r->uri()));
        $this->assertCount(5, $routes);
        foreach ($routes as $route) {
            $mw = $route->gatherMiddleware();
            $this->assertContains('throttle:api-tier', $mw);
            if (in_array('api.staff:benefits:redeem', $mw, true)) {
                continue; // partner operators and staff hold benefits:redeem (a staff scope)
            }
            $this->assertContains('api.key', $mw);
            $this->assertNotEmpty(preg_grep('/^api\.scope:benefits:/', $mw));
        }
        $this->getJson('/api/v1/benefits')->assertStatus(401);
    }

    public function test_lists_benefits_within_the_tier_with_eligibility(): void
    {
        $me = $this->listed('Ann', 'micro-small-enterprise');
        $open = $this->benefit();
        $this->benefit(['min_tier_rank' => 3]);
        $this->benefit(['status' => BenefitStatus::Draft]);
        $this->benefit(['ends_at' => now()->subDay()]);

        $this->getJson('/api/v1/benefits', $this->keyFor($me, ['benefits:read']))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.eligibility.eligible', true);
    }

    public function test_scope_is_required(): void
    {
        $me = $this->listed('Ann');
        $this->getJson('/api/v1/benefits', $this->keyFor($me, ['profile:read']))
            ->assertStatus(403)->assertJsonPath('required_scope', 'benefits:read');
    }

    public function test_show_hides_drafts_as_404_problem(): void
    {
        $me = $this->listed('Ann');
        $draft = $this->benefit(['status' => BenefitStatus::Draft]);
        $this->getJson('/api/v1/benefits/'.$draft->id, $this->keyFor($me, ['benefits:read']))
            ->assertStatus(404)->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/api/v1/benefits/'.$this->benefit()->slug, $this->keyFor($me, ['benefits:read']))->assertOk();
    }

    public function test_claim_issues_a_voucher_records_an_event_and_enforces_the_member_cap(): void
    {
        $me = $this->listed('Ann');
        $benefit = $this->benefit(['per_member_limit' => 1]);
        $key = $this->keyFor($me, ['benefits:write', 'benefits:read']);

        $this->postJson("/api/v1/benefits/{$benefit->id}/claim", [], $key)
            ->assertCreated()->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.benefit.id', $benefit->id);

        $this->assertSame(1, $benefit->fresh()->claimed_count);
        $this->assertDatabaseHas('outbox_events', ['type' => 'benefits.voucher.claimed.v1']);

        $this->postJson("/api/v1/benefits/{$benefit->id}/claim", [], $key)
            ->assertStatus(409)->assertHeader('Content-Type', 'application/problem+json');

        $this->getJson('/api/v1/vouchers/me', $key)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_total_cap_lets_only_the_last_voucher_go(): void
    {
        $benefit = $this->benefit(['total_limit' => 1]);
        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new ClaimBenefit($benefit->id, $this->member('A')->id));

        $this->expectExceptionObject(RuleViolation::conflict('All vouchers for this benefit have been claimed.'));
        $bus->dispatch(new ClaimBenefit($benefit->id, $this->member('B')->id));
    }

    public function test_lapsed_standing_and_low_tier_are_forbidden(): void
    {
        $me = $this->listed('Ann', 'micro-small-enterprise');
        $key = $this->keyFor($me, ['benefits:write']);

        $this->postJson('/api/v1/benefits/'.$this->benefit(['min_tier_rank' => 2])->id.'/claim', [], $key)->assertStatus(403);

        $this->app->instance(CompanyStanding::class, new class implements CompanyStanding
        {
            public function isInGoodStanding(int $userId): bool
            {
                return false;
            }
        });
        $this->postJson('/api/v1/benefits/'.$this->benefit()->id.'/claim', [], $key)->assertStatus(403);
        $this->postJson('/api/v1/benefits/'.$this->benefit(['requires_good_standing' => false])->id.'/claim', [], $key)->assertCreated();
    }

    public function test_partner_operator_redeems_own_vouchers_only(): void
    {
        $operator = $this->listed('Operator');
        $other = $this->listed('Other operator');
        $mine = $this->partner($operator);
        $this->partner($other);
        $member = $this->member('Ann');
        $voucher = Voucher::query()->findOrFail($this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($this->benefit([], $mine)->id, $member->id)));

        $this->postJson('/api/v1/vouchers/redeem', ['code' => $voucher->code], $this->keyFor($other, ['benefits:redeem']))->assertStatus(404);

        $key = $this->keyFor($operator, ['benefits:redeem']);
        $this->postJson('/api/v1/vouchers/redeem', ['code' => strtolower($voucher->code)], $key)
            ->assertOk()->assertJsonPath('data.status', 'redeemed')->assertJsonMissingPath('data.member');
        $this->postJson('/api/v1/vouchers/redeem', ['code' => $voucher->code], $key)->assertStatus(409);

        $event = DB::table('outbox_events')->where('type', 'benefits.voucher.redeemed.v1')->first();
        $payload = json_decode($event->payload, true);
        $this->assertSame([(string) $voucher->id, (string) $voucher->benefit_id, $member->id], [$payload['voucher_id'], $payload['benefit_id'], $payload['member_id']]);
        $this->assertDatabaseHas('benefit_history', ['subject_type' => 'voucher', 'action' => 'redeemed']);
    }

    public function test_expired_voucher_cannot_be_redeemed_and_unknown_code_is_404(): void
    {
        $admin = $this->admin();
        $benefit = $this->benefit(['ends_at' => now()->addDay()]);
        $voucher = Voucher::query()->findOrFail($this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($benefit->id, $this->member('Ann')->id)));
        $this->travel(2)->days();

        $this->actingAs($admin)->post('/admin/benefits/redeem', ['code' => $voucher->code])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/benefits/redeem', ['code' => 'FB-NOPE-NOPE'])->assertSessionHasErrors('code');
    }

    public function test_voucher_resolver_is_tagged_and_shows_no_personal_data(): void
    {
        $member = $this->member('Secret Name');
        $voucher = Voucher::query()->findOrFail($this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($this->benefit()->id, $member->id)));

        $resolvers = iterator_to_array($this->app->tagged(VerifiableResolver::TAG));
        $doc = collect($resolvers)->map(fn ($r) => $r->resolve($voucher->verify_token))->filter()->first();

        $this->assertNotNull($doc);
        $this->assertSame('benefit_voucher', $doc->kind);
        $this->assertTrue($doc->valid);
        $this->assertStringNotContainsString('Secret', json_encode($doc->facts));
        $this->assertStringNotContainsString($voucher->code, json_encode($doc->facts));
        $this->assertNull((new VoucherResolver)->resolve(str_repeat('a', 40)));
    }

    public function test_openapi_documents_benefit_operations(): void
    {
        $spec = $this->getJson('/api/v1/openapi.json')->assertOk()->json();
        $this->assertArrayHasKey('/benefits/{benefit}/claim', $spec['paths']);
        $this->assertSame('benefits:redeem', $spec['paths']['/vouchers/redeem']['post']['x-required-scope']);
        $this->assertArrayHasKey('/analytics/membership', $spec['paths']);
    }

    public function test_non_member_cannot_claim(): void
    {
        $outsider = User::factory()->create();
        $this->expectException(RuleViolation::class);
        $this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($this->benefit()->id, $outsider->id));
    }
}
