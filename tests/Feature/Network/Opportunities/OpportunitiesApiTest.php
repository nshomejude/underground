<?php

declare(strict_types=1);

namespace Tests\Feature\Network\Opportunities;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Shared\Api\OpenApi\Registry;

final class OpportunitiesApiTest extends OpportunitiesTestCase
{
    public function test_every_route_requires_a_key_a_scope_the_limiter_and_metering(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^api/v1/(opportunities|deals|matches)#', $r->uri()));

        $this->assertCount(18, $routes);
        foreach ($routes as $route) {
            $mw = $route->gatherMiddleware();
            $this->assertContains('api.key', $mw, $route->uri());
            $this->assertContains('throttle:api-tier', $mw, $route->uri());
            $this->assertContains('api.meter', $mw, $route->uri());
            $this->assertNotEmpty(preg_grep('/^api\.scope:/', $mw), $route->uri().' has no scope');
        }

        $this->getJson('/api/v1/opportunities')->assertStatus(401);
    }

    public function test_every_operation_is_in_the_openapi_document_and_scopes_are_registered(): void
    {
        $ids = collect(app(Registry::class)->operations())->map(fn ($op) => $op->operationId)->all();
        foreach (['listOpportunities', 'createOpportunity', 'getOpportunity', 'updateOpportunity', 'changeOpportunityStatus', 'withdrawOpportunity',
            'listOpportunityMatches', 'respondToOpportunity', 'listOpportunityResponses', 'decideOpportunityResponse', 'listDeals', 'createDeal',
            'getDeal', 'advanceDealStage', 'getMyMatchmakingStats', 'listMemberMatches', 'listMatchedOpportunities', 'rateMatch'] as $id) {
            $this->assertContains($id, $ids);
        }

        foreach (['opportunities:read', 'opportunities:write', 'deals:read', 'deals:write', 'matches:write'] as $scope) {
            $this->assertArrayHasKey($scope, config('api.scopes'));
        }
        $this->assertSame('deals:read', config('api.webhooks.events')['network.opportunity.stage_changed.v1']);
        $this->assertSame('opportunities:read', config('api.webhooks.events')['network.opportunity.created.v1']);
    }

    public function test_a_member_posts_an_opportunity_and_the_event_is_recorded(): void
    {
        $alice = $this->listed('Alice');

        $id = $this->postOpportunity($alice);

        $this->getJson("/api/v1/opportunities/{$id}", $this->key($alice))
            ->assertOk()
            ->assertJsonPath('data.title', 'Solar panels for rural clinics')
            ->assertJsonPath('data.value.max_minor', 5_000_000)
            ->assertJsonPath('data.value.currency', 'XAF')
            ->assertJsonPath('data.is_mine', true)
            ->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('outbox_events', ['type' => 'network.opportunity.created.v1', 'aggregate_id' => (string) $id]);
        $payload = json_decode((string) \DB::table('outbox_events')->where('type', 'network.opportunity.created.v1')->value('payload'), true);
        $this->assertSame((string) $alice->id, $payload['member_id']);
        $this->assertSame((string) $id, $payload['opportunity_id']);
    }

    public function test_invalid_input_is_problem_json(): void
    {
        $alice = $this->listed('Alice');

        $this->postJson('/api/v1/opportunities', ['type' => 'barter', 'title' => 'x', 'sectors' => ['nope']], $this->key($alice))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonStructure(['errors' => ['type', 'title', 'description', 'sectors.0']]);

        $this->postJson('/api/v1/opportunities', [
            'type' => 'sell', 'title' => 'Cocoa beans', 'description' => 'Grade one cocoa beans available from our cooperative.',
            'sectors' => ['agriculture-food'], 'value_min_minor' => 10, 'value_max_minor' => 5,
        ], $this->key($alice))->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');

        $this->postJson('/api/v1/opportunities', [
            'type' => 'sell', 'title' => 'Cocoa beans', 'description' => 'Grade one cocoa beans available from our cooperative.',
            'sectors' => ['agriculture-food'], 'deadline' => now()->subDay()->toDateString(),
        ], $this->key($alice))->assertStatus(422);
    }

    public function test_scopes_are_enforced(): void
    {
        $alice = $this->listed('Alice');

        $this->getJson('/api/v1/opportunities', $this->key($alice, ['directory:read']))
            ->assertStatus(403)->assertJsonPath('required_scope', 'opportunities:read');
        $this->postJson('/api/v1/opportunities', [], $this->key($alice, ['opportunities:read']))
            ->assertStatus(403)->assertJsonPath('required_scope', 'opportunities:write');
    }

    public function test_non_members_are_turned_away(): void
    {
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->getJson('/api/v1/opportunities', $this->key($outsider))->assertStatus(403);
    }

    public function test_listing_shows_open_postings_and_hides_blocked_members_both_ways(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $dan = $this->listed('Dan', 'standard-company');

        $brunos = $this->postOpportunity($bruno, ['title' => 'Bruno buys panels']);
        $caras = $this->postOpportunity($cara, ['title' => 'Cara buys panels']);
        $dans = $this->postOpportunity($dan, ['title' => 'Dan buys panels']);
        $this->connect($alice, $cara, 'blocked');   // Alice blocked Cara
        $this->connect($dan, $alice, 'blocked');    // Dan blocked Alice

        $titles = collect($this->getJson('/api/v1/opportunities', $this->key($alice))->assertOk()->json('data'))->pluck('title')->all();
        $this->assertSame(['Bruno buys panels'], $titles);

        $this->getJson("/api/v1/opportunities/{$caras}", $this->key($alice))->assertNotFound();
        $this->getJson("/api/v1/opportunities/{$dans}", $this->key($alice))->assertNotFound();
        $this->getJson("/api/v1/opportunities/{$brunos}", $this->key($alice))->assertOk()->assertJsonPath('data.is_mine', false);

        // And the other way round: Cara and Dan do not see Alice's posting.
        $alices = $this->postOpportunity($alice, ['title' => 'Alice buys panels']);
        $this->getJson("/api/v1/opportunities/{$alices}", $this->key($cara))->assertNotFound();
        $this->getJson("/api/v1/opportunities/{$alices}", $this->key($dan))->assertNotFound();
        $this->postJson("/api/v1/opportunities/{$alices}/responses", ['message' => 'We can supply these panels quickly.'], $this->key($dan))->assertNotFound();
    }

    public function test_connections_only_postings_need_a_connection(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $id = $this->postOpportunity($alice, ['visibility' => 'connections']);
        $this->connect($alice, $bruno);

        $this->getJson("/api/v1/opportunities/{$id}", $this->key($bruno))->assertOk();
        $this->getJson("/api/v1/opportunities/{$id}", $this->key($cara))->assertNotFound();
        $this->assertCount(0, $this->getJson('/api/v1/opportunities', $this->key($cara))->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/opportunities', $this->key($bruno))->json('data'));
    }

    public function test_listing_is_cursor_paginated_and_filters(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $this->postOpportunity($bruno, ['title' => 'First buying request']);
        $this->postOpportunity($bruno, ['title' => 'Second selling offer', 'type' => 'sell', 'sectors' => ['agriculture-food']]);
        $this->postOpportunity($bruno, ['title' => 'Third buying request']);

        $page = $this->getJson('/api/v1/opportunities?limit=2', $this->key($alice))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/v1/opportunities?limit=2&cursor='.$page->json('meta.next_cursor'), $this->key($alice))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'First buying request');

        $this->getJson('/api/v1/opportunities?type=sell', $this->key($alice))->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Second selling offer');
        $this->getJson('/api/v1/opportunities?sector[]=agriculture-food', $this->key($alice))->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/opportunities?q=THIRD', $this->key($alice))->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/opportunities?mine=1', $this->key($alice))->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/opportunities?mine=1', $this->key($bruno))->assertJsonCount(3, 'data');
    }

    public function test_only_the_owner_edits_closes_and_withdraws(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $id = $this->postOpportunity($alice);

        $this->patchJson("/api/v1/opportunities/{$id}", ['title' => 'Hijacked title'], $this->key($bruno))->assertNotFound();
        $this->patchJson("/api/v1/opportunities/{$id}", ['title' => 'Solar panels, revised'], $this->key($alice))
            ->assertOk()->assertJsonPath('data.title', 'Solar panels, revised');
        $this->patchJson("/api/v1/opportunities/{$id}", ['value_min_minor' => 9_000_000], $this->key($alice))->assertStatus(422);

        $this->postJson("/api/v1/opportunities/{$id}/status", ['status' => 'closed'], $this->key($bruno))->assertNotFound();
        $this->postJson("/api/v1/opportunities/{$id}/status", ['status' => 'closed'], $this->key($alice))->assertOk()->assertJsonPath('data.status', 'closed');
        $this->postJson("/api/v1/opportunities/{$id}/status", ['status' => 'withdrawn'], $this->key($alice))->assertStatus(409);
        $this->patchJson("/api/v1/opportunities/{$id}", ['title' => 'Too late now'], $this->key($alice))->assertStatus(409);
        $this->assertDatabaseHas('outbox_events', ['type' => 'network.opportunity.status_changed.v1', 'aggregate_id' => (string) $id]);

        // Closed postings drop out of other members' view.
        $this->getJson("/api/v1/opportunities/{$id}", $this->key($bruno))->assertNotFound();

        $other = $this->postOpportunity($alice, ['title' => 'Another request']);
        $this->deleteJson("/api/v1/opportunities/{$other}", [], $this->key($alice))->assertNoContent();
        $this->assertDatabaseHas('opportunities', ['id' => $other, 'status' => 'withdrawn']);
    }

    public function test_responding_and_accepting_opens_a_deal(): void
    {
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['buyer']]);
        $bruno = $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['producer'], 'country' => 'Cameroon']);
        $id = $this->postOpportunity($alice);

        $this->postJson("/api/v1/opportunities/{$id}/responses", ['message' => 'Hi'], $this->key($bruno))->assertStatus(422);
        $this->postJson("/api/v1/opportunities/{$id}/responses", ['message' => 'We manufacture panels in Douala.'], $this->key($alice))->assertStatus(422);

        $responseId = $this->postJson("/api/v1/opportunities/{$id}/responses", ['message' => 'We manufacture panels in Douala.'], $this->key($bruno))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/opportunities/{$id}/responses", ['message' => 'Following up on our offer.'], $this->key($bruno))->assertStatus(409);
        $this->assertDatabaseHas('outbox_events', ['type' => 'network.opportunity.responded.v1', 'aggregate_id' => (string) $id]);
        $this->assertGreaterThan(0, (int) \DB::table('opportunity_responses')->where('id', $responseId)->value('match_score'));

        $this->getJson("/api/v1/opportunities/{$id}/responses", $this->key($bruno))->assertNotFound();
        $this->getJson("/api/v1/opportunities/{$id}/responses", $this->key($alice))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.member.name', 'Bruno');
        $this->getJson("/api/v1/opportunities/{$id}", $this->key($bruno))->assertJsonPath('data.my_response.status', 'pending');

        $this->postJson("/api/v1/opportunities/{$id}/responses/{$responseId}/decision", ['action' => 'accept'], $this->key($bruno))->assertNotFound();
        $dealId = $this->postJson("/api/v1/opportunities/{$id}/responses/{$responseId}/decision", ['action' => 'accept'], $this->key($alice))
            ->assertOk()->assertJsonPath('data.status', 'accepted')->json('data.deal_id');
        $this->postJson("/api/v1/opportunities/{$id}/responses/{$responseId}/decision", ['action' => 'decline'], $this->key($alice))->assertStatus(409);

        $this->getJson("/api/v1/deals/{$dealId}", $this->key($bruno))
            ->assertOk()->assertJsonPath('data.stage', 'contacted')->assertJsonPath('data.role', 'counterparty')
            ->assertJsonPath('data.opportunity_id', $id)->assertJsonPath('data.value.minor', 5_000_000);

        $event = \DB::table('outbox_events')->where('type', 'network.opportunity.stage_changed.v1')->first();
        $payload = json_decode((string) $event->payload, true);
        $this->assertSame((string) $id, $payload['opportunity_id']);
        $this->assertNull($payload['from']);
        $this->assertSame('contacted', $payload['to']);
        $this->assertSame(5_000_000, $payload['value_minor']);
        $this->assertSame('XAF', $payload['currency']);
        $this->assertSame((string) $alice->id, $payload['member_id']);
    }

    public function test_opportunity_matches_rank_companies_with_reasons_and_skip_blocked_members(): void
    {
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['finance-investments'], 'supply_chain_roles' => ['financier']]);
        $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['producer'], 'country' => 'Cameroon']);
        $cara = $this->listed('Cara', 'standard-company', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['manufacturer']]);
        $this->listed('Dora', 'standard-company', ['sectors' => ['media-communications'], 'supply_chain_roles' => ['advisor'], 'open_to_collaboration' => false]);
        $blocked = $this->listed('Eve', 'standard-company', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['producer'], 'country' => 'Cameroon']);
        $this->connect($blocked, $alice, 'blocked');
        $id = $this->postOpportunity($alice);

        $res = $this->getJson("/api/v1/opportunities/{$id}/matches", $this->key($alice))->assertOk();
        $names = collect($res->json('data'))->pluck('member.name')->all();

        $this->assertSame(['Bruno', 'Cara'], $names);
        $this->assertContains('Based in Cameroon', $res->json('data.0.reasons'));
        $this->assertSame('high', $res->json('data.0.band'));
        $this->assertStringNotContainsString($cara->email, $res->getContent());

        $this->getJson("/api/v1/opportunities/{$id}/matches", $this->key($cara))->assertNotFound();
        $this->assertSame(2, \DB::table('match_impressions')->where('viewer_id', $alice->id)->where('surface', 'api')->count());
    }

    public function test_opportunities_matched_to_my_company(): void
    {
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['producer']]);
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $this->postOpportunity($bruno, ['title' => 'Bruno needs panels']);
        $this->postOpportunity($bruno, ['title' => 'Bruno sells media', 'type' => 'sell', 'sectors' => ['media-communications'], 'wanted_roles' => []]);
        $this->postOpportunity($cara, ['title' => 'Cara needs panels']);
        $this->connect($cara, $alice, 'blocked');
        $this->postOpportunity($alice, ['title' => 'My own request']);

        $res = $this->getJson('/api/v1/matches/opportunities', $this->key($alice))->assertOk();

        $this->assertSame(['Bruno needs panels'], collect($res->json('data'))->pluck('opportunity.title')->all());
        $this->assertNotEmpty($res->json('data.0.reasons'));
        $this->assertDatabaseHas('match_impressions', ['viewer_id' => $alice->id, 'subject_type' => 'opportunity']);
    }
}
