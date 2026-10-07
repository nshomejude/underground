<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Motion;
use App\Models\Vote;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Governance\GovernanceTestCase;

final class GovernanceApiTest extends GovernanceTestCase
{
    private const ALL = ['motions:read', 'motions:vote', 'motions:create'];

    public function test_every_governance_route_requires_a_key_a_scope_and_the_tier_limiter(): void
    {
        $expected = [
            'api.v1.motions.index' => 'motions:read', 'api.v1.motions.show' => 'motions:read',
            'api.v1.motions.store' => 'motions:create', 'api.v1.motions.update' => 'motions:create',
            'api.v1.motions.publish' => 'motions:create', 'api.v1.motions.cancel' => 'motions:create',
            'api.v1.motions.votes.store' => 'motions:vote',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $name);
            $this->assertContains('throttle:api-tier', $middleware, $name);
            $this->assertContains('api.scope:'.$scope, $middleware, $name);
        }
    }

    public function test_requests_without_a_key_are_rejected(): void
    {
        $this->getJson('/api/v1/motions')->assertUnauthorized();
        $this->postJson('/api/v1/motions/1/votes', ['choice' => 'For'])->assertUnauthorized();
    }

    public function test_a_key_without_the_scope_is_forbidden(): void
    {
        $user = $this->voter();
        $motion = $this->openMotion();

        $this->getJson('/api/v1/motions', $this->apiKey($user, ['motions:vote']))->assertForbidden();
        $this->postJson("/api/v1/motions/{$motion->id}/votes", ['choice' => 'For'], $this->apiKey($user, ['motions:read']))->assertForbidden();
        $this->postJson('/api/v1/motions', $this->motionPayload(), $this->apiKey($user, ['motions:read', 'motions:vote']))->assertForbidden();
    }

    public function test_tier_caps_the_scopes_a_key_can_use(): void
    {
        $affiliate = $this->voter('Aff', 'micro-small-enterprise');
        $principal = $this->voter('Prin', 'standard-company');

        $this->postJson('/api/v1/motions', $this->motionPayload(), $this->apiKey($affiliate, ['motions:create']))
            ->assertForbidden()->assertJsonPath('required_scope', 'motions:create');
        $this->postJson('/api/v1/motions', $this->motionPayload(), $this->apiKey($principal, ['motions:create']))->assertForbidden();
        $this->getJson('/api/v1/motions', $this->apiKey($affiliate, ['motions:read']))->assertOk();
    }

    public function test_members_list_and_read_motions_they_may_see(): void
    {
        $user = $this->voter('Prin', 'standard-company');
        $visible = $this->openMotion(['min_tier_rank' => 2]);
        $this->openMotion(['min_tier_rank' => 3]);
        $this->openMotion(['status' => Motion::DRAFT, 'published_at' => null]);

        $this->getJson('/api/v1/motions', $this->apiKey($user, ['motions:read']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonPath('meta.has_more', false);

        $this->getJson("/api/v1/motions/{$visible->id}", $this->apiKey($user, ['motions:read']))
            ->assertOk()
            ->assertJsonPath('data.title', $visible->title)
            ->assertJsonPath('data.permissions.can_vote', true)
            ->assertJsonPath('data.results', null);

        $hidden = Motion::query()->where('min_tier_rank', 3)->firstOrFail();
        $this->getJson("/api/v1/motions/{$hidden->id}", $this->apiKey($user, ['motions:read']))->assertNotFound()
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_listing_pages_with_a_cursor(): void
    {
        $user = $this->voter();
        foreach (range(1, 3) as $i) {
            $this->openMotion();
        }

        $first = $this->getJson('/api/v1/motions?limit=2', $this->apiKey($user, ['motions:read']))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $this->getJson('/api/v1/motions?limit=2&cursor='.$cursor, $this->apiKey($user, ['motions:read']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/v1/motions?bucket=bogus', $this->apiKey($user, ['motions:read']))->assertStatus(422);
    }

    public function test_voting_is_one_ballot_per_member_and_returns_only_your_own(): void
    {
        $user = $this->voter();
        $motion = $this->openMotion(['allow_change' => false]);
        $key = $this->apiKey($user, ['motions:vote']);

        $this->postJson("/api/v1/motions/{$motion->id}/votes", ['choice' => 'For', 'comment' => 'yes'], $key)
            ->assertCreated()->assertJsonPath('data.choice', 'For')->assertJsonPath('data.comment', 'yes');

        $this->postJson("/api/v1/motions/{$motion->id}/votes", ['choice' => 'Against'], $key)
            ->assertStatus(409)->assertJsonPath('type', config('api.problem_base_uri').'/vote-already-cast');
        $this->assertSame(1, Vote::query()->count());

        $this->postJson("/api/v1/motions/{$motion->id}/votes", [], $key)->assertStatus(422);
    }

    public function test_an_ineligible_tier_cannot_vote_and_a_bad_choice_is_rejected(): void
    {
        $affiliate = $this->voter('Aff', 'micro-small-enterprise');
        $principalOnly = $this->openMotion(['min_tier_rank' => 2]);
        $open = $this->openMotion();

        $this->postJson("/api/v1/motions/{$principalOnly->id}/votes", ['choice' => 'For'], $this->apiKey($affiliate, ['motions:vote']))->assertForbidden();
        $this->postJson("/api/v1/motions/{$open->id}/votes", ['choice' => 'Maybe'], $this->apiKey($affiliate, ['motions:vote']))->assertStatus(422);
    }

    public function test_anonymous_motions_never_expose_voters_or_private_comments(): void
    {
        $voter = $this->voter();
        $admin = $this->voter('Creator');
        $motion = $this->openMotion(['anonymous' => true, 'show_results' => 'live', 'created_by' => $admin->id]);

        $this->postJson("/api/v1/motions/{$motion->id}/votes", ['choice' => 'For', 'comment' => 'secret'], $this->apiKey($voter, ['motions:vote']))->assertCreated()->assertJsonPath('data.comment', null);

        $body = $this->getJson("/api/v1/motions/{$motion->id}", $this->apiKey($admin, ['motions:read']))->assertOk();
        $this->assertSame([], $body->json('data.voters'));
        $this->assertSame(1, $body->json('data.results.counts.For'));
    }

    public function test_a_sovereign_member_creates_publishes_and_cancels_a_motion(): void
    {
        $creator = $this->voter();
        $key = $this->apiKey($creator, ['motions:create', 'motions:read']);

        $draft = $this->postJson('/api/v1/motions', $this->motionPayload(), $key)->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $draft->json('data.id');

        $this->putJson("/api/v1/motions/{$id}", $this->motionPayload(['title' => 'Renamed charter motion']), $key)->assertOk()->assertJsonPath('data.title', 'Renamed charter motion');
        $this->postJson("/api/v1/motions/{$id}/publish", [], $key)->assertOk()->assertJsonPath('data.status', 'open');
        $this->postJson("/api/v1/motions/{$id}/publish", [], $key)->assertStatus(409);
        $this->postJson("/api/v1/motions/{$id}/cancel", ['reason' => 'No longer needed'], $key)->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertCount(1, $this->recordedEvents('governance.motion.opened.v1'));
    }

    public function test_publishing_directly_and_validation_errors(): void
    {
        $creator = $this->voter();
        $key = $this->apiKey($creator, ['motions:create']);

        $this->postJson('/api/v1/motions', $this->motionPayload(['publish' => true]), $key)->assertCreated()->assertJsonPath('data.status', 'open');
        $this->postJson('/api/v1/motions', $this->motionPayload(['title' => 'x']), $key)->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/api/v1/motions', $this->motionPayload(['closes_at' => now()->addMinutes(10)->format('Y-m-d\TH:i')]), $key)->assertStatus(422);
    }
}
