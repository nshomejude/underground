<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Infrastructure\ApiProduct\Models\ApiUsage;
use Infrastructure\ApiProduct\Models\ApiUsageDaily;

final class MeteringTest extends ApiProductTestCase
{
    public function test_each_request_is_recorded_with_key_endpoint_status_and_latency(): void
    {
        $user = $this->approved();
        $key = $user->createToken('erp', ['verification:read']);

        $this->api($key->plainTextToken)->getJson('/api/v1/verification/status')->assertOk();

        $row = ApiUsage::query()->sole();
        $this->assertSame($key->accessToken->id, (int) $row->token_id);
        $this->assertSame($user->id, (int) $row->user_id);
        $this->assertSame('GET', $row->method);
        $this->assertSame('api/v1/verification/status', $row->endpoint);
        $this->assertSame(200, $row->status);
        $this->assertGreaterThanOrEqual(0, $row->latency_ms);
    }

    public function test_failed_requests_are_recorded_too_but_unauthenticated_ones_are_not(): void
    {
        $user = $this->approved();

        $this->api($this->token($user, ['directory:read']))->getJson('/api/v1/verification/status')->assertForbidden();
        $this->api()->getJson('/api/v1/verification/status')->assertUnauthorized();

        $this->assertSame([403], ApiUsage::query()->pluck('status')->all());
    }

    public function test_responses_carry_quota_headers(): void
    {
        config(['api.quotas.sovereign-partner' => 100]);

        $this->api($this->token($this->approved()))->getJson('/api/v1/verification/status')
            ->assertOk()->assertHeader('X-Quota-Limit', '100')->assertHeader('X-Quota-Remaining', '99');
    }

    public function test_the_monthly_quota_is_enforced_per_tier_with_problem_json_and_retry_after(): void
    {
        config(['api.quotas.sovereign-partner' => 2, 'api.quotas.corporate-affiliate' => 1000]);
        $user = $this->approved();
        $token = $this->token($user);

        $this->api($token)->getJson('/api/v1/verification/status')->assertOk();
        $this->api($token)->getJson('/api/v1/verification/status')->assertOk();

        $blocked = $this->api($token)->getJson('/api/v1/verification/status');
        $blocked->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 429)
            ->assertJsonPath('quota', 2)
            ->assertHeader('X-Quota-Remaining', '0');
        $retry = (int) $blocked->headers->get('Retry-After');
        $this->assertGreaterThan(0, $retry);
        $this->assertLessThanOrEqual(31 * 86400, $retry);

        // The blocked call was logged as 429 and did not use up more quota.
        $this->assertSame([200, 200, 429], ApiUsage::query()->orderBy('id')->pluck('status')->all());

        // Another member on a roomier tier is unaffected (quota is per member and tier).
        $other = $this->approved('Affiliate', 'corporate-affiliate');
        $this->api($this->token($other))->getJson('/api/v1/verification/status')->assertOk();
    }

    public function test_quota_is_shared_across_a_members_keys_and_survives_a_cold_cache(): void
    {
        config(['api.quotas.sovereign-partner' => 2]);
        $user = $this->approved();
        $one = $this->token($user, ['verification:read'], 'one');
        $two = $this->token($user, ['verification:read'], 'two');

        $this->api($one)->getJson('/api/v1/verification/status')->assertOk();
        $this->api($two)->getJson('/api/v1/verification/status')->assertOk();

        Cache::flush(); // counter is re-seeded from the usage table
        $this->api($one)->getJson('/api/v1/verification/status')->assertStatus(429);
    }

    public function test_rollup_aggregates_a_day_idempotently_and_prunes_old_rows(): void
    {
        $user = $this->approved();
        $key = $user->createToken('k', ['verification:read']);
        $day = CarbonImmutable::parse('2026-09-30');
        foreach ([[200, 10], [200, 30], [500, 50]] as [$status, $latency]) {
            ApiUsage::query()->create([
                'token_id' => $key->accessToken->id, 'user_id' => $user->id, 'method' => 'GET', 'endpoint' => 'api/v1/verification/status',
                'status' => $status, 'latency_ms' => $latency, 'created_at' => $day->setTime(12, 0),
            ]);
        }
        ApiUsage::query()->create(['token_id' => null, 'user_id' => $user->id, 'method' => 'GET', 'endpoint' => 'api/v1/old', 'status' => 200, 'latency_ms' => 1, 'created_at' => now()->subDays(60)]);

        $this->artisan('api:usage-rollup', ['--date' => '2026-09-30'])->assertSuccessful();
        $this->artisan('api:usage-rollup', ['--date' => '2026-09-30'])->assertSuccessful();

        $daily = ApiUsageDaily::query()->sole();
        $this->assertSame('2026-09-30', $daily->date->toDateString());
        $this->assertSame(3, $daily->requests);
        $this->assertSame(1, $daily->errors);
        $this->assertSame(30, $daily->avg_latency_ms);
        $this->assertSame(50, $daily->max_latency_ms);
        $this->assertSame(3, ApiUsage::query()->count(), 'the 60-day-old raw row was pruned');
    }

    public function test_the_rollup_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('api:usage-rollup')->assertSuccessful();
    }
}
