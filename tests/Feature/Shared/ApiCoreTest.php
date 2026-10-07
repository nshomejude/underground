<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Shared\Api\ApiKeys;
use Shared\Api\CursorPaginator;
use Shared\Api\InvalidCursor;
use Shared\Api\OpenApi\Operation;
use Shared\Api\OpenApi\Registry;
use Shared\Api\ScopePolicy;
use Shared\Exceptions\DomainRuleViolation;
use Tests\Feature\Messaging\MessagingTestCase;

final class ApiCoreTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'api.key', 'api.scope:directory:read', 'throttle:api-tier', 'api.etag'])
            ->get('/api/v1/_t/read', fn () => ['data' => ['ok' => true]]);
        Route::middleware(['api', 'api.key', 'api.scope:connections:write'])
            ->post('/api/v1/_t/write', fn () => ['data' => 'written']);
        Route::middleware('api')->get('/api/v1/_t/domain', fn () => throw new DomainRuleViolation('Not allowed now.', 'not-allowed-now', 409, ['hint' => 'later']));
        Route::middleware('api')->get('/api/v1/_t/boom', fn () => throw new \RuntimeException('secret internals'));
    }

    private function verified(User $user): User
    {
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);

        return $user;
    }

    private function key(User $user, array $abilities = ['directory:read']): string
    {
        return $user->createToken('test', $abilities)->plainTextToken;
    }

    private function bearer(string $key): array
    {
        return ['Authorization' => 'Bearer '.$key];
    }

    public function test_missing_and_invalid_keys_get_a_401_problem(): void
    {
        $this->getJson('/api/v1/_t/read')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertJsonPath('status', 401)
            ->assertJsonPath('title', 'Unauthorized');

        $this->getJson('/api/v1/_t/read', $this->bearer('ugn_nonsense'))->assertStatus(401);
    }

    public function test_valid_key_with_scope_passes_and_is_stamped_used(): void
    {
        $user = $this->member('Alice');
        $key = $this->key($user);

        $this->getJson('/api/v1/_t/read', $this->bearer($key))->assertOk()->assertJsonPath('data.ok', true);

        $this->assertNotNull($user->tokens()->first()->last_used_at);
        $this->assertStringContainsString('|ugn_', $key);
        $this->assertNotSame($key, $user->tokens()->first()->token, 'only the hash is stored');
    }

    public function test_expired_key_is_rejected(): void
    {
        $user = $this->member('Alice');
        $key = $user->createToken('old', ['directory:read'], now()->subMinute())->plainTextToken;

        $this->getJson('/api/v1/_t/read', $this->bearer($key))->assertStatus(401);
    }

    public function test_key_without_the_scope_is_403_with_required_scope(): void
    {
        $user = $this->verified($this->member('Bruno', 'standard-company'));
        $key = $this->key($user, ['profile:read']);

        $this->getJson('/api/v1/_t/read', $this->bearer($key))
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('required_scope', 'directory:read');
    }

    public function test_non_member_cannot_use_a_key(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/_t/read', $this->bearer($this->key($user)))
            ->assertStatus(403)->assertJsonPath('type', rtrim(config('api.problem_base_uri'), '/').'/membership-required');
    }

    public function test_scopes_are_capped_by_tier(): void
    {
        $policy = $this->app->make(ScopePolicy::class);
        $affiliate = $this->verified($this->member('Cara', 'micro-small-enterprise'));
        $circle = $this->verified($this->member('Dan', 'standard-company'));
        $sovereign = $this->verified($this->member('Eve', 'institutional-partner'));

        $this->assertContains('directory:read', $policy->allowedFor($affiliate));
        $this->assertNotContains('connections:write', $policy->allowedFor($affiliate));
        $this->assertNotContains('webhooks:manage', $policy->allowedFor($affiliate));
        $this->assertContains('connections:write', $policy->allowedFor($circle));
        $this->assertNotContains('motions:create', $policy->allowedFor($circle));
        $this->assertContains('motions:create', $policy->allowedFor($sovereign));
        $this->assertEqualsCanonicalizing(array_keys(config('api.scopes')), $policy->allowedFor($sovereign));
    }

    public function test_scopes_are_capped_by_verification_state(): void
    {
        $policy = $this->app->make(ScopePolicy::class);
        $unverified = $this->member('Fay', 'institutional-partner');

        $allowed = $policy->allowedFor($unverified);
        $this->assertContains('directory:read', $allowed);
        $this->assertNotContains('connections:write', $allowed);
        $this->assertNotContains('messages:write', $allowed);
        $this->assertNotContains('motions:create', $allowed);
        $this->assertSame([], $policy->allowedFor(User::factory()->create()));
    }

    public function test_issuing_a_key_beyond_the_tier_is_refused(): void
    {
        $affiliate = $this->verified($this->member('Cara', 'micro-small-enterprise'));
        $issuer = $this->app->make(ApiKeys::class);

        $this->assertSame(['directory:read'], $issuer->issue($affiliate, 'ok', ['directory:read'])->accessToken->abilities);

        try {
            $issuer->issue($affiliate, 'too much', ['directory:read', 'connections:write']);
            $this->fail('expected refusal');
        } catch (DomainRuleViolation $e) {
            $this->assertSame(['connections:write'], $e->extensions()['denied_scopes']);
        }
    }

    public function test_a_token_minted_beyond_the_tier_is_still_refused_at_request_time(): void
    {
        $affiliate = $this->verified($this->member('Cara', 'micro-small-enterprise'));
        $key = $this->key($affiliate, ['connections:write']);

        $this->postJson('/api/v1/_t/write', [], $this->bearer($key))->assertStatus(403)
            ->assertJsonPath('required_scope', 'connections:write');

        $circle = $this->verified($this->member('Dan', 'standard-company'));
        $this->postJson('/api/v1/_t/write', [], $this->bearer($this->key($circle, ['connections:write'])))->assertOk();
    }

    public function test_rate_limit_is_per_key_by_tier_and_returns_429_problem(): void
    {
        config(['api.rate_limits.1' => 2]);
        $user = $this->member('Alice', 'micro-small-enterprise');
        $key = $this->key($user);

        $this->getJson('/api/v1/_t/read', $this->bearer($key))->assertOk();
        $this->getJson('/api/v1/_t/read', $this->bearer($key))->assertOk();
        $this->getJson('/api/v1/_t/read', $this->bearer($key))
            ->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('Retry-After')
            ->assertJsonPath('status', 429);

        // A different key has its own budget.
        $other = $this->key($this->member('Bruno', 'micro-small-enterprise'));
        $this->getJson('/api/v1/_t/read', $this->bearer($other))->assertOk();
    }

    public function test_higher_tiers_get_higher_limits(): void
    {
        config(['api.rate_limits.1' => 1, 'api.rate_limits.3' => 3]);
        $sovereign = $this->key($this->member('Eve', 'institutional-partner'));

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/v1/_t/read', $this->bearer($sovereign))->assertOk();
        }
        $this->getJson('/api/v1/_t/read', $this->bearer($sovereign))->assertStatus(429);
    }

    public function test_etag_and_conditional_get(): void
    {
        $key = $this->key($this->member('Alice'));

        $first = $this->getJson('/api/v1/_t/read', $this->bearer($key))->assertOk()->assertHeader('ETag');
        $etag = $first->headers->get('ETag');

        $this->getJson('/api/v1/_t/read', $this->bearer($key) + ['If-None-Match' => $etag])->assertStatus(304);
        $this->getJson('/api/v1/_t/read', $this->bearer($key) + ['If-None-Match' => 'W/"other"'])->assertOk();
    }

    public function test_problem_shapes(): void
    {
        $base = rtrim(config('api.problem_base_uri'), '/');

        $this->postJson('/api/v1/inquiries', [])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', $base.'/validation')
            ->assertJsonPath('status', 422)
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'errors']);

        $this->getJson('/api/v1/definitely-not-here')
            ->assertStatus(404)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', $base.'/not-found');

        $this->getJson('/api/v1/capabilities/no-such-capability')->assertStatus(404)
            ->assertHeader('Content-Type', 'application/problem+json');

        $this->deleteJson('/api/v1/capabilities')->assertStatus(405)
            ->assertHeader('Content-Type', 'application/problem+json');

        $this->getJson('/api/v1/_t/domain')
            ->assertStatus(409)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', $base.'/not-allowed-now')
            ->assertJsonPath('detail', 'Not allowed now.')
            ->assertJsonPath('hint', 'later');

        config(['app.debug' => false]);
        $this->getJson('/api/v1/_t/boom')
            ->assertStatus(500)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonMissing(['detail' => 'secret internals']);
    }

    public function test_non_api_routes_are_not_rendered_as_problems(): void
    {
        $response = $this->get('/this-page-does-not-exist')->assertStatus(404);

        $this->assertStringNotContainsString('problem+json', (string) $response->headers->get('Content-Type'));
    }

    public function test_cursor_paginator_walks_a_result_set(): void
    {
        User::factory()->count(5)->create();
        $seen = [];
        $cursor = null;

        do {
            $page = CursorPaginator::paginate(User::query(), $cursor, 2, map: fn (User $u) => $u->id);
            $seen = array_merge($seen, $page['data']);
            $cursor = $page['meta']['next_cursor'];
            $this->assertSame($cursor !== null, $page['meta']['has_more']);
        } while ($cursor !== null);

        $this->assertSame(User::query()->orderBy('id')->pluck('id')->all(), $seen);

        $desc = CursorPaginator::paginate(User::query(), null, 2, descending: true, map: fn (User $u) => $u->id);
        $this->assertSame(User::query()->orderByDesc('id')->limit(2)->pluck('id')->all(), $desc['data']);
        $this->assertSame(100, CursorPaginator::paginate(User::query(), null, 5000)['meta']['limit']);
    }

    public function test_cursor_paginator_rejects_a_garbage_cursor(): void
    {
        $this->expectException(InvalidCursor::class);

        CursorPaginator::paginate(User::query(), '%%%not-a-cursor');
    }

    public function test_openapi_document_lists_public_endpoints_and_registered_operations(): void
    {
        $this->app->make(Registry::class)->add(new Operation(
            'POST', '/_t/things', 'createThing', 'Create a thing', ['Things'],
            scope: 'connections:write', requestSchema: ['type' => 'object'],
        ));

        $doc = $this->getJson('/api/v1/openapi.json')->assertOk()->assertHeader('ETag')->json();

        $this->assertSame('3.1.0', $doc['openapi']);
        foreach (['/capabilities', '/sectors/{slug}', '/inquiries', '/membership/tiers', '/openapi.json'] as $path) {
            $this->assertArrayHasKey($path, $doc['paths']);
        }
        $this->assertSame([], $doc['paths']['/capabilities']['get']['security']);

        $op = $doc['paths']['/_t/things']['post'];
        $this->assertSame([['ApiKey' => ['connections:write']]], $op['security']);
        $this->assertArrayHasKey('422', $op['responses']);
        $this->assertSame('Idempotency-Key', collect($op['parameters'])->firstWhere('in', 'header')['name']);
        $this->assertArrayHasKey('Problem', $doc['components']['schemas']);
        $this->assertArrayHasKey('ApiKey', $doc['components']['securitySchemes']);
    }
}
