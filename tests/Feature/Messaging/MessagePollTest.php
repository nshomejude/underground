<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Models\Message;
use Illuminate\Support\Facades\DB;

final class MessagePollTest extends MessagingTestCase
{
    public function test_poll_without_new_messages_writes_nothing_and_returns_no_content(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        $last = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $b->id, 'read_at' => now()]);

        $writes = [];
        DB::listen(function ($q) use (&$writes): void {
            if (preg_match('/^\s*(update|insert|delete)\b/i', $q->sql) && ! str_contains($q->sql, 'sessions') && ! str_contains($q->sql, 'cache')) {
                $writes[] = $q->sql;
            }
        });

        $this->actingAs($a)->get(route('messages.poll', [$c, 'after' => $last->id, 'seen' => 0]))->assertNoContent();

        $this->assertSame([], $writes);
    }

    public function test_poll_returns_seen_changes_even_without_new_messages(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        $mine = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $a->id, 'read_at' => now()]);

        $this->actingAs($a)->getJson(route('messages.poll', [$c, 'after' => $mine->id, 'seen' => 0]))
            ->assertOk()->assertJsonPath('seen_id', $mine->id)->assertJsonCount(0, 'messages');
    }

    public function test_new_messages_from_the_other_party_are_marked_read(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        $new = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $b->id]);

        $this->actingAs($a)->getJson(route('messages.poll', [$c, 'after' => 0]))
            ->assertOk()->assertJsonPath('messages.0.id', $new->id)->assertJsonPath('unread', 0);

        $this->assertNotNull($new->fresh()->read_at);
    }

    public function test_poll_is_throttled_at_thirty_per_minute(): void
    {
        [$a, , $c] = $this->connectedPair();

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($a)->getJson(route('messages.poll', $c))->assertSuccessful();
        }

        $this->actingAs($a)->getJson(route('messages.poll', $c))->assertStatus(429);
    }
}
