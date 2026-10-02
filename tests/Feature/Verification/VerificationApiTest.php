<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use Tests\Feature\ApiProduct\ApiProductTestCase;

final class VerificationApiTest extends ApiProductTestCase
{
    public function test_status_requires_a_key(): void
    {
        $this->api()->getJson('/api/v1/verification/status')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_status_requires_the_verification_read_scope(): void
    {
        $user = $this->approved();

        $this->api($this->token($user, ['directory:read']))->getJson('/api/v1/verification/status')
            ->assertForbidden()
            ->assertJsonPath('status', 403);
    }

    public function test_status_returns_the_key_owners_verification_state(): void
    {
        $user = $this->approved();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        CompanyVerification::factory()->inReview()->create(['user_id' => $user->id]);
        IdentityVerification::factory()->approved()->create(); // someone else's: must not leak

        $this->api($this->token($user))->getJson('/api/v1/verification/status')
            ->assertOk()
            ->assertJsonPath('data.identity.status', 'approved')
            ->assertJsonPath('data.identity.verified', true)
            ->assertJsonPath('data.company.status', 'in_review')
            ->assertJsonPath('data.company.verified', false)
            ->assertJsonPath('data.company.expires_at', null)
            ->assertJsonMissingPath('data.identity.document_number_last4');
    }

    public function test_a_member_with_nothing_submitted_sees_none(): void
    {
        $user = $this->approved();

        $this->api($this->token($user))->getJson('/api/v1/verification/status')
            ->assertOk()->assertJsonPath('data.identity.status', 'none')->assertJsonPath('data.company.status', 'none');
    }

    public function test_the_response_is_cacheable_by_etag(): void
    {
        $user = $this->approved();
        $token = $this->token($user);

        $etag = $this->api($token)->getJson('/api/v1/verification/status')->assertOk()->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->api($token)->withHeaders(['If-None-Match' => $etag])->getJson('/api/v1/verification/status')->assertStatus(304);
    }

    public function test_the_operation_is_published_in_the_openapi_spec(): void
    {
        $this->getJson('/api/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('paths./verification/status.get.operationId', 'getVerificationStatus')
            ->assertJsonPath('paths./verification/status.get.x-required-scope', 'verification:read');
    }

    public function test_there_is_no_document_upload_through_the_api(): void
    {
        $user = $this->approved();

        $this->api($this->token($user))->postJson('/api/v1/verification/identity/files')->assertNotFound();
        $this->api($this->token($user))->postJson('/api/v1/verification/status')->assertStatus(405);
    }
}
