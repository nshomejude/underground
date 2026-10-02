<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Connection;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Governance\GovernanceTestCase;

final class MessagingApiTest extends GovernanceTestCase
{
    /** @return array{0: User, 1: User, 2: Conversation} two verified members with an accepted connection */
    private function pair(): array
    {
        $a = $this->voter('Alice Adeyemi');
        $b = $this->voter('Bruno Bello', 'principal-circle');
        $connection = Connection::query()->create(['requester_id' => $a->id, 'addressee_id' => $b->id, 'status' => 'accepted', 'responded_at' => now()]);

        return [$a, $b, $this->ensureConversation($connection)];
    }

    public function test_every_messaging_route_requires_a_key_a_scope_and_the_tier_limiter(): void
    {
        $expected = [
            'api.v1.conversations.index' => 'messages:read', 'api.v1.conversations.messages.index' => 'messages:read',
            'api.v1.conversations.messages.store' => 'messages:write', 'api.v1.conversations.read' => 'messages:write',
            'api.v1.conversations.messages.report' => 'messages:write',
        ];

        foreach ($expected as $name => $scope) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('api.key', $middleware, $name);
            $this->assertContains('throttle:api-tier', $middleware, $name);
            $this->assertContains('api.scope:'.$scope, $middleware, $name);
        }
    }

    public function test_keys_and_scopes_are_required(): void
    {
        [$a, , $c] = $this->pair();

        $this->getJson('/api/v1/conversations')->assertUnauthorized();
        $this->getJson('/api/v1/conversations', $this->apiKey($a, ['messages:write']))->assertForbidden();
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'hi'], $this->apiKey($a, ['messages:read']))->assertForbidden();
    }

    public function test_corporate_affiliates_cannot_hold_the_write_scope(): void
    {
        $affiliate = $this->voter('Aff', 'corporate-affiliate');

        $this->getJson('/api/v1/conversations', $this->apiKey($affiliate, ['messages:read']))->assertOk();
        $this->postJson('/api/v1/conversations/1/read', [], $this->apiKey($affiliate, ['messages:write']))->assertForbidden();
    }

    public function test_members_without_identity_verification_cannot_write(): void
    {
        $a = $this->voter('NoId', identity: false);

        $this->postJson('/api/v1/conversations/1/read', [], $this->apiKey($a, ['messages:write']))->assertForbidden();
    }

    public function test_sending_and_listing_messages_between_connected_members(): void
    {
        [$a, $b, $c] = $this->pair();
        $send = $this->apiKey($a, ['messages:write']);

        $sent = $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => "  Hello Bruno\nsecond line "], $send)
            ->assertCreated()->assertJsonPath('data.body', "Hello Bruno\nsecond line")->assertJsonPath('data.mine', true);

        $this->assertCount(1, $this->recordedEvents('messaging.message.sent.v1'));
        $this->assertArrayNotHasKey('body', $this->recordedEvents('messaging.message.sent.v1')[0]['payload']);

        $this->getJson('/api/v1/conversations', $this->apiKey($b, ['messages:read']))
            ->assertOk()->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.last_message.id', $sent->json('data.id'));

        $this->getJson("/api/v1/conversations/{$c->id}/messages", $this->apiKey($b, ['messages:read']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mine', false);

        $this->postJson("/api/v1/conversations/{$c->id}/read", [], $this->apiKey($b, ['messages:write']))->assertOk()->assertJsonPath('data.marked_read', 1);
        $this->getJson('/api/v1/conversations', $this->apiKey($b, ['messages:read']))->assertJsonPath('data.0.unread', 0);
    }

    public function test_polling_newer_messages_with_a_cursor(): void
    {
        [$a, $b, $c] = $this->pair();
        Message::factory()->count(3)->create(['conversation_id' => $c->id, 'sender_id' => $b->id]);
        $key = $this->apiKey($a, ['messages:read']);

        $older = $this->getJson("/api/v1/conversations/{$c->id}/messages?limit=2", $key)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $latest = $older->json('meta.latest_cursor');

        Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $b->id]);
        $newer = $this->getJson("/api/v1/conversations/{$c->id}/messages?direction=newer&cursor={$latest}", $key)->assertOk();

        $this->assertGreaterThanOrEqual(1, count($newer->json('data')));
        $this->assertSame($newer->json('data.0.id'), min(array_column($newer->json('data'), 'id')));
    }

    public function test_outsiders_and_closed_conversations_are_refused(): void
    {
        [$a, $b, $c] = $this->pair();
        $carol = $this->voter('Carol', 'principal-circle');

        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'hi'], $this->apiKey($carol, ['messages:write']))->assertNotFound();
        $this->getJson("/api/v1/conversations/{$c->id}/messages", $this->apiKey($carol, ['messages:read']))->assertNotFound();

        $c->link->update(['status' => 'blocked']);
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'hi'], $this->apiKey($a, ['messages:write']))
            ->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/api/v1/conversations', $this->apiKey($b, ['messages:read']))->assertJsonCount(0, 'data');
    }

    public function test_message_validation_and_repeat_protection(): void
    {
        [$a, , $c] = $this->pair();
        $key = $this->apiKey($a, ['messages:write']);

        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => ''], $key)->assertStatus(422);
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => str_repeat('x', 2001)], $key)->assertStatus(422);

        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'same'], $key)->assertCreated();
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'same'], $key)->assertCreated();
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'same'], $key)->assertStatus(422);
    }

    public function test_reporting_a_message(): void
    {
        [$a, $b, $c] = $this->pair();
        $theirs = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $b->id]);
        $mine = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $a->id]);
        $key = $this->apiKey($a, ['messages:write']);

        $this->postJson("/api/v1/conversations/{$c->id}/messages/{$mine->id}/report", [], $key)->assertForbidden();
        $this->postJson("/api/v1/conversations/{$c->id}/messages/{$theirs->id}/report", ['reason' => 'Spam'], $key)->assertStatus(202);

        $this->assertSame('Spam', $theirs->fresh()->report_reason);
        $this->assertSame($a->id, $theirs->fresh()->reported_by);
        $this->assertCount(1, $this->recordedEvents('messaging.message.reported.v1'));
    }
}
