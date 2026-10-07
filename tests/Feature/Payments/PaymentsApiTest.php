<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use Illuminate\Support\Facades\DB;
use Tests\Feature\ApiProduct\ApiProductTestCase;

final class PaymentsApiTest extends ApiProductTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.default' => 'fake', 'payments.channels' => ['mtn_momo' => null, 'orange_money' => null]]);
    }

    private function body(array $overrides = []): array
    {
        return $overrides + ['purpose' => 'donation', 'amount_minor' => 2500, 'msisdn' => '677123456', 'description' => 'Gift'];
    }

    public function test_a_member_starts_a_donation_and_reads_it_back(): void
    {
        $user = $this->approved();
        $token = $this->token($user, ['payments:read', 'payments:write']);

        $created = $this->api($token)->postJson('/api/v1/payments', $this->body())
            ->assertCreated()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.channel', 'mtn_momo')
            ->assertJsonPath('data.member_id', $user->id)
            ->assertJsonPath('data.msisdn', '+237 6** *** 456');
        $id = $created->json('data.id');

        $this->api($token)->getJson("/api/v1/payments/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->api($token)->getJson('/api/v1/payments')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.has_more', false);
    }

    public function test_the_idempotency_key_replays_the_same_payment(): void
    {
        $token = $this->token($this->approved(), ['payments:write']);

        $first = $this->api($token)->withHeader('Idempotency-Key', 'k-1')->postJson('/api/v1/payments', $this->body())->json('data.id');
        $second = $this->api($token)->withHeader('Idempotency-Key', 'k-1')->postJson('/api/v1/payments', $this->body())->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, DB::table('payment_intents')->count());
    }

    public function test_scopes_are_enforced(): void
    {
        $token = $this->token($this->approved(), ['payments:read']);

        $this->api($token)->postJson('/api/v1/payments', $this->body())
            ->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->api()->getJson('/api/v1/payments')->assertUnauthorized();
    }

    public function test_another_members_payment_is_not_found(): void
    {
        $owner = $this->approved('Owner');
        $id = $this->api($this->token($owner, ['payments:write']))->postJson('/api/v1/payments', $this->body())->json('data.id');
        $other = $this->token($this->approved('Other'), ['payments:read']);

        $this->api($other)->getJson("/api/v1/payments/{$id}")
            ->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->api($other)->getJson('/api/v1/payments')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_input_is_a_problem_response(): void
    {
        $token = $this->token($this->approved(), ['payments:write']);

        $this->api($token)->postJson('/api/v1/payments', $this->body(['purpose' => 'dues', 'amount_minor' => 0]))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonValidationErrors(['purpose', 'amount_minor'], 'errors');
        $this->api($token)->postJson('/api/v1/payments', $this->body(['msisdn' => '12345']))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_operations_scopes_and_webhook_events_are_published(): void
    {
        $doc = $this->getJson('/api/v1/openapi.json')->assertOk()->json();

        $this->assertSame('payments:write', $doc['paths']['/payments']['post']['x-required-scope']);
        $this->assertSame('payments:read', $doc['paths']['/payments/{id}']['get']['x-required-scope']);
        $this->assertArrayHasKey('Payment', $doc['components']['schemas']);
        $this->assertArrayHasKey('payments:read', config('api.scopes'));
        $this->assertSame('payments:read', config('api.webhooks.events')['payments.payment.succeeded.v1']);
    }
}
