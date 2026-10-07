<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use Application\Governance\Proposals\Commands\CreateProposal;
use Illuminate\Support\Facades\Route;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Shared\Api\OpenApi\Registry;

final class ProposalApiTest extends ProposalTestCase
{
    private const RW = ['proposals:read', 'proposals:write'];

    public function test_every_route_requires_a_key_a_scope_the_limiter_and_the_meter(): void
    {
        $expected = [
            'api.v1.proposals.index' => 'proposals:read', 'api.v1.proposals.show' => 'proposals:read',
            'api.v1.proposals.comments.index' => 'proposals:read',
            'api.v1.proposals.store' => 'proposals:write', 'api.v1.proposals.update' => 'proposals:write',
            'api.v1.proposals.submit' => 'proposals:write', 'api.v1.proposals.support' => 'proposals:write',
            'api.v1.proposals.support.destroy' => 'proposals:write', 'api.v1.proposals.comments.store' => 'proposals:write',
            'api.v1.proposals.comments.report' => 'proposals:write',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $name);
            $this->assertContains('throttle:api-tier', $middleware, $name);
            $this->assertContains('api.meter', $middleware, $name);
            $this->assertContains('api.scope:'.$scope, $middleware, $name);
        }

        $this->assertArrayHasKey('proposals:write', config('api.scopes'));
        $this->assertArrayHasKey('governance.proposal.promoted.v1', config('api.webhooks.events'));
    }

    public function test_operations_are_registered_in_openapi(): void
    {
        $ids = array_map(fn ($op) => $op->operationId, $this->app->make(Registry::class)->operations());

        foreach (['listProposals', 'getProposal', 'createProposal', 'updateProposal', 'submitProposal', 'supportProposal', 'withdrawProposalSupport', 'listProposalComments', 'commentOnProposal', 'reportProposalComment'] as $id) {
            $this->assertContains($id, $ids);
        }
    }

    public function test_keys_and_scopes_are_enforced(): void
    {
        $user = $this->voter();

        $this->getJson('/api/v1/proposals')->assertUnauthorized();
        $this->postJson('/api/v1/proposals', $this->payload(), $this->apiKey($user, ['proposals:read']))->assertForbidden();
        $this->getJson('/api/v1/proposals', $this->apiKey($user, ['proposals:write']))->assertForbidden();
    }

    public function test_the_full_member_flow_over_the_api(): void
    {
        $author = $this->voter('Author');
        $key = $this->apiKey($author, self::RW);

        $created = $this->postJson('/api/v1/proposals', $this->payload(), $key)
            ->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.viewer.can_edit', true)
            ->assertJsonPath('data.attachments.0.url', 'https://example.org/study.pdf');
        $id = $created->json('data.id');

        $this->putJson("/api/v1/proposals/{$id}", $this->payload(['title' => 'Revised port fee proposal']), $key)
            ->assertOk()->assertJsonPath('data.title', 'Revised port fee proposal');
        $this->postJson("/api/v1/proposals/{$id}/submit", [], $key)->assertOk()->assertJsonPath('data.status', 'submitted');

        $supporter = $this->voter('Supporter');
        $skey = $this->apiKey($supporter, self::RW);
        $this->postJson("/api/v1/proposals/{$id}/support", [], $skey)
            ->assertOk()->assertJsonPath('data.supporters_count', 1)->assertJsonPath('data.viewer.supported', true);
        $this->deleteJson("/api/v1/proposals/{$id}/support", [], $skey)->assertOk()->assertJsonPath('data.supporters_count', 0);

        $comment = $this->postJson("/api/v1/proposals/{$id}/comments", ['body' => 'Strongly agree'], $skey)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/proposals/{$id}/comments", ['body' => 'Thanks', 'parent_id' => $comment], $key)->assertCreated();
        $this->postJson("/api/v1/proposals/{$id}/comments/{$comment}/report", ['reason' => 'test'], $key)->assertStatus(202);

        $this->getJson("/api/v1/proposals/{$id}/comments", $skey)
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.parent_id', $comment)->assertJsonMissingPath('data.0.reports_count');

        $this->getJson('/api/v1/proposals?category=advocacy&q=port', $skey)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/proposals?status=bogus', $skey)->assertStatus(422);
    }

    public function test_errors_are_problem_json_and_drafts_404_for_others(): void
    {
        $author = $this->voter('Author');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));
        $otherKey = $this->apiKey($this->voter('Other'), self::RW);

        $this->getJson("/api/v1/proposals/{$id}", $otherKey)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson("/api/v1/proposals/{$id}/support", [], $otherKey)->assertNotFound();
        $this->postJson("/api/v1/proposals/{$id}/support", [], $this->apiKey($author, self::RW))
            ->assertStatus(409)->assertJsonPath('type', config('api.problem_base_uri').'/proposal-own-support');
        $this->postJson('/api/v1/proposals', ['title' => 'x'], $this->apiKey($author, self::RW))->assertStatus(422);
        $this->postJson('/api/v1/proposals', $this->payload(['attachments' => [['url' => 'http://insecure.example']]]), $this->apiKey($author, self::RW))->assertStatus(422);
    }

    public function test_an_idempotency_key_replays_the_create(): void
    {
        $author = $this->voter('Author');
        $headers = $this->apiKey($author, self::RW) + ['Idempotency-Key' => 'prop-create-1'];

        $first = $this->postJson('/api/v1/proposals', $this->payload(), $headers)->assertCreated()->json('data.id');
        $second = $this->postJson('/api/v1/proposals', $this->payload(), $headers)->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, ProposalRecord::query()->count());
    }
}
