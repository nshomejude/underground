<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use Application\Petitions\Commands\ModeratePetition;
use Illuminate\Support\Facades\Route;
use Shared\Api\OpenApi\Registry;

final class PetitionApiTest extends PetitionsTestCase
{
    private const ALL = ['petitions:read', 'petitions:write'];

    public function test_every_route_requires_a_key_a_scope_and_the_tier_limiter(): void
    {
        $expected = [
            'api.v1.petitions.index' => 'petitions:read', 'api.v1.petitions.show' => 'petitions:read',
            'api.v1.petitions.certificate' => 'petitions:read', 'api.v1.petitions.participation-certificate' => 'petitions:read',
            'api.v1.petitions.store' => 'petitions:write', 'api.v1.petitions.signatures.store' => 'petitions:write',
            'api.v1.petitions.signatures.destroy' => 'petitions:write',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $name);
            $this->assertContains('throttle:api-tier', $middleware, $name);
            $this->assertContains('api.scope:'.$scope, $middleware, $name);
        }
    }

    public function test_requests_need_a_key_and_the_scope(): void
    {
        $this->getJson('/api/v1/petitions')->assertUnauthorized();

        $user = $this->voter();
        $this->getJson('/api/v1/petitions', $this->apiKey($user, ['petitions:write']))->assertForbidden();
        $this->postJson('/api/v1/petitions', $this->payload(), $this->apiKey($user, ['petitions:read']))->assertForbidden();
    }

    public function test_create_list_show_sign_and_withdraw(): void
    {
        $author = $this->voter('Author Person');

        $created = $this->postJson('/api/v1/petitions', $this->payload(), $this->apiKey($author, self::ALL))
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = (int) $created->json('data.id');

        $other = $this->voter('Other Member');
        $this->getJson("/api/v1/petitions/{$id}", $this->apiKey($other, self::ALL))
            ->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');

        $this->bus()->dispatch(new ModeratePetition($id, $this->admin()->id, true));

        $this->getJson('/api/v1/petitions', $this->apiKey($other, self::ALL))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.has_more', false);

        $this->postJson("/api/v1/petitions/{$id}/signatures", ['signer_role' => 'CFO'], $this->apiKey($other, self::ALL))
            ->assertCreated()->assertJsonPath('data.petition.signatures', 1)->assertJsonPath('data.petition.viewer.signed', true);

        $this->postJson("/api/v1/petitions/{$id}/signatures", [], $this->apiKey($other, self::ALL))
            ->assertStatus(409)->assertHeader('Content-Type', 'application/problem+json');

        $this->deleteJson("/api/v1/petitions/{$id}/signatures", [], $this->apiKey($other, self::ALL))->assertNoContent();
        $this->getJson("/api/v1/petitions/{$id}", $this->apiKey($other, self::ALL))->assertOk()->assertJsonPath('data.signatures', 0);
    }

    public function test_validation_errors_are_problem_json(): void
    {
        $this->postJson('/api/v1/petitions', $this->payload(['signature_goal' => 0]), $this->apiKey($this->voter(), self::ALL))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_certificates_download_through_the_api(): void
    {
        $ada = $this->voter('Ada Obi');
        $petition = $this->closedPetition([$ada, $this->voter('Ben Eze')]);

        $this->getJson("/api/v1/petitions/{$petition->id}", $this->apiKey($ada, self::ALL))
            ->assertOk()->assertJsonPath('data.outcome', 'succeeded')->assertJsonPath('data.viewer.can_download_certificate', true);

        $this->get("/api/v1/petitions/{$petition->id}/certificate", $this->apiKey($ada, ['petitions:read']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/v1/petitions/{$petition->id}/participation-certificate", $this->apiKey($ada, ['petitions:read']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->getJson("/api/v1/petitions/{$petition->id}/certificate", $this->apiKey($this->voter('Stranger'), ['petitions:read']))
            ->assertNotFound();
    }

    public function test_operations_are_in_the_openapi_document(): void
    {
        $doc = json_decode(json_encode($this->app->make(Registry::class)->toArray()), true);

        $this->assertArrayHasKey('/petitions', $doc['paths']);
        $this->assertArrayHasKey('post', $doc['paths']['/petitions/{id}/signatures']);
        $this->assertArrayHasKey('/petitions/{id}/participation-certificate', $doc['paths']);
        $this->assertArrayHasKey('petitions:write', config('api.scopes'));
    }
}
