<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class NetworkApiTest extends NetworkTestCase
{
    public function test_every_network_and_plans_route_requires_a_key_a_scope_and_the_tier_limiter(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^api/v1/(directory|profile|connections|plans|plan-requests)#', $r->uri()));

        $this->assertCount(14, $routes);

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $route->uri());
            $this->assertContains('throttle:api-tier', $middleware, $route->uri());
            $this->assertNotEmpty(preg_grep('/^api\.scope:/', $middleware), $route->uri().' has no scope');
        }
    }

    public function test_requests_without_a_key_are_unauthenticated(): void
    {
        foreach (['/api/v1/directory', '/api/v1/profile', '/api/v1/connections', '/api/v1/plans', '/api/v1/plan-requests'] as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }
    }

    public function test_directory_lists_other_listed_members_with_cursor_pagination(): void
    {
        $me = $this->listed('Alice Adeyemi');
        $this->listed('Bruno Bello', 'standard-company');
        $this->listed('Cara Cole', 'standard-company');
        $hidden = $this->listed('Hidden Hana', 'standard-company', ['visibility' => 'hidden']);

        $page = $this->getJson('/api/v1/directory?limit=1', $this->keyFor($me, ['directory:read']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', true);

        $second = $this->getJson('/api/v1/directory?limit=5&cursor='.$page->json('meta.next_cursor'), $this->keyFor($me, ['directory:read']))
            ->assertOk()->assertJsonPath('meta.has_more', false);

        $names = collect([$page->json('data.0.name'), ...collect($second->json('data'))->pluck('name')]);
        $this->assertEqualsCanonicalizing(['Bruno Bello', 'Cara Cole'], $names->all());
        $this->assertNotContains($hidden->name, $names->all());
        $this->assertNotContains('Alice Adeyemi', $names->all());
        $this->assertStringNotContainsString($me->email, json_encode($page->json()));
    }

    public function test_directory_filters_by_sector(): void
    {
        $me = $this->listed('Alice');
        $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources']]);
        $this->listed('Cara', 'standard-company', ['sectors' => ['finance-investments']]);

        $this->getJson('/api/v1/directory?sector[]=finance-investments', $this->keyFor($me, ['directory:read']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Cara');
    }

    public function test_directory_needs_the_directory_scope(): void
    {
        $me = $this->listed('Alice');

        $this->getJson('/api/v1/directory', $this->keyFor($me, ['profile:read']))
            ->assertStatus(403)->assertJsonPath('required_scope', 'directory:read');
    }

    public function test_directory_is_closed_to_users_who_are_not_approved_members(): void
    {
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->getJson('/api/v1/directory', $this->keyFor($outsider, ['directory:read']))->assertStatus(403);
    }

    public function test_member_by_slug_and_hidden_or_unknown_members_are_404(): void
    {
        $me = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $hidden = $this->listed('Hana', 'standard-company', ['visibility' => 'hidden']);
        $key = $this->keyFor($me, ['directory:read']);

        $this->getJson('/api/v1/directory/'.$bruno->profile->slug, $key)
            ->assertOk()->assertJsonPath('data.name', 'Bruno')->assertJsonPath('data.relation', 'none');
        $this->getJson('/api/v1/directory/'.$hidden->profile->slug, $key)->assertStatus(404);
        $this->getJson('/api/v1/directory/no-such-member', $key)->assertStatus(404);
    }

    public function test_matches_rank_by_score(): void
    {
        $me = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources']]);
        $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources']]);

        $this->getJson('/api/v1/directory/matches', $this->keyFor($me, ['directory:read']))
            ->assertOk()->assertJsonPath('data.0.member.name', 'Bruno')->assertJsonStructure(['data' => [['score', 'reasons']]]);
    }

    public function test_profile_can_be_read_and_changed_with_the_right_scopes(): void
    {
        $me = $this->listed('Alice');

        $this->getJson('/api/v1/profile', $this->keyFor($me, ['profile:read']))->assertOk()->assertJsonPath('data.name', 'Alice');

        $this->patchJson('/api/v1/profile', ['headline' => 'New headline'], $this->keyFor($me, ['profile:read']))->assertStatus(403);

        $this->patchJson('/api/v1/profile', ['headline' => 'New headline', 'sectors' => ['finance-investments']], $this->keyFor($me, ['profile:write']))
            ->assertOk()->assertJsonPath('data.headline', 'New headline');

        $this->assertSame('New headline', MemberProfile::query()->where('user_id', $me->id)->value('headline'));
        $this->assertDatabaseHas('outbox_events', ['type' => 'network.profile.updated.v1', 'aggregate_id' => (string) $me->profile->id]);
    }

    public function test_profile_validation_errors_are_problem_json(): void
    {
        $me = $this->listed('Alice');

        $this->patchJson('/api/v1/profile', ['sectors' => ['not-a-sector'], 'website' => 'nope'], $this->keyFor($me, ['profile:write']))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json')->assertJsonStructure(['errors' => ['sectors.0', 'website']]);
    }

    public function test_connection_request_accept_and_remove_flow(): void
    {
        $alice = $this->listed('Alice', 'standard-company');
        $bruno = $this->listed('Bruno', 'standard-company');

        $id = $this->postJson('/api/v1/connections', [
            'member' => $bruno->profile->slug, 'kind' => 'connect', 'message' => 'Let us talk about regional infrastructure financing.',
        ], $this->keyFor($alice, ['connections:write']))->assertCreated()->json('data.id');

        $this->assertDatabaseHas('outbox_events', ['type' => 'network.connection.requested.v1', 'aggregate_id' => (string) $id]);

        $this->getJson('/api/v1/connections?view=received', $this->keyFor($bruno, ['connections:read']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.direction', 'received');

        $this->postJson("/api/v1/connections/{$id}/respond", ['action' => 'accept'], $this->keyFor($bruno, ['connections:write']))
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('conversations', ['connection_id' => $id]);
        $this->assertDatabaseHas('outbox_events', ['type' => 'network.connection.accepted.v1']);

        $this->getJson('/api/v1/connections', $this->keyFor($alice, ['connections:read']))
            ->assertOk()->assertJsonPath('data.0.status', 'accepted')->assertJsonPath('data.0.member.name', 'Bruno');

        $this->deleteJson("/api/v1/connections/{$id}", [], $this->keyFor($alice, ['connections:write']))->assertNoContent();
        $this->assertNull(Connection::query()->find($id));
    }

    public function test_pending_request_can_be_withdrawn_and_emits_an_event(): void
    {
        $alice = $this->listed('Alice', 'standard-company');
        $bruno = $this->listed('Bruno', 'standard-company');
        $connection = Connection::factory()->between($alice, $bruno)->create();

        $this->deleteJson("/api/v1/connections/{$connection->id}", [], $this->keyFor($bruno, ['connections:write']))->assertStatus(403);

        $this->deleteJson("/api/v1/connections/{$connection->id}", [], $this->keyFor($alice, ['connections:write']))->assertNoContent();
        $this->assertDatabaseHas('outbox_events', ['type' => 'network.connection.withdrawn.v1', 'aggregate_id' => (string) $connection->id]);
    }

    public function test_connection_rules_are_enforced_through_the_api(): void
    {
        $alice = $this->listed('Alice', 'standard-company');
        $bruno = $this->listed('Bruno', 'standard-company');
        $key = $this->keyFor($alice, ['connections:write']);
        $body = ['member' => $bruno->profile->slug, 'kind' => 'connect', 'message' => 'A reasonably long introduction message.'];

        $this->postJson('/api/v1/connections', $body, $key)->assertCreated();
        $this->postJson('/api/v1/connections', $body, $key)->assertStatus(409);
        $this->postJson('/api/v1/connections', ['member' => $alice->profile->slug] + $body, $key)->assertStatus(422);
        $this->postJson('/api/v1/connections', ['message' => 'short'] + $body, $key)->assertStatus(422);
    }

    public function test_rank_one_members_cannot_hold_a_write_key_and_unverified_members_cannot_connect(): void
    {
        $affiliate = $this->listed('Cara', 'micro-small-enterprise');
        $this->postJson('/api/v1/connections', ['member' => 'x', 'kind' => 'connect', 'message' => 'A reasonably long introduction message.'], $this->keyFor($affiliate, ['connections:write']))
            ->assertStatus(403);

        $unverified = $this->member('Una', 'standard-company');
        $unverified->forceFill(['email_verified_at' => now()])->save();
        $this->postJson('/api/v1/connections', ['member' => 'x', 'kind' => 'connect', 'message' => 'A reasonably long introduction message.'], $this->keyFor($unverified, ['connections:write']))
            ->assertStatus(403);
    }

    public function test_connections_list_needs_its_scope(): void
    {
        $me = $this->listed('Alice');

        $this->getJson('/api/v1/connections', $this->keyFor($me, ['directory:read']))->assertStatus(403);
    }

    public function test_the_tier_limiter_applies_per_key(): void
    {
        config(['api.rate_limits.3' => 2]);
        $me = $this->listed('Alice', 'institutional-partner');
        $key = $this->keyFor($me, ['profile:read']);

        $this->getJson('/api/v1/profile', $key)->assertOk();
        $this->getJson('/api/v1/profile', $key)->assertOk();
        $this->getJson('/api/v1/profile', $key)->assertStatus(429);
        $this->assertSame(1, DB::table('member_profiles')->where('user_id', $me->id)->count());
    }
}
