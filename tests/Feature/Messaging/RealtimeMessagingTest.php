<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Models\Connection;
use App\Models\Message;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Infrastructure\Messaging\Realtime\ConversationReadBroadcast;
use Infrastructure\Messaging\Realtime\MessageSentBroadcast;
use Infrastructure\Messaging\Realtime\MessagingChannels;
use Infrastructure\Messaging\Realtime\UnreadCountBroadcast;
use RuntimeException;

final class RealtimeMessagingTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A real (signing) broadcaster so /broadcasting/auth runs the channel callbacks.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'app_id' => 'test-app',
                'options' => ['host' => '127.0.0.1', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);
        MessagingChannels::register();
    }

    private function authorize(mixed $user, string $channel): TestResponse
    {
        return $this->actingAs($user)->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel]);
    }

    public function test_participants_may_join_the_conversation_channel(): void
    {
        [$a, $b, $c] = $this->connectedPair();

        $this->authorize($a, 'conversation.'.$c->id)->assertOk()->assertJsonStructure(['auth']);
        $this->authorize($b, 'conversation.'.$c->id)->assertOk();
    }

    public function test_outsiders_may_not_join_the_conversation_channel(): void
    {
        [, , $c] = $this->connectedPair();
        $outsider = $this->member('Olu Outsider');

        $this->authorize($outsider, 'conversation.'.$c->id)->assertForbidden();
        $this->authorize($outsider, 'conversation.999999')->assertForbidden();
    }

    public function test_blocked_members_may_not_join_the_conversation_channel(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        Connection::query()->whereKey($c->connection_id)->update(['status' => 'blocked']);

        $this->authorize($a, 'conversation.'.$c->id)->assertForbidden();
        $this->authorize($b, 'conversation.'.$c->id)->assertForbidden();
    }

    public function test_user_channel_is_private_to_its_owner(): void
    {
        [$a, $b] = $this->connectedPair();

        $this->authorize($a, 'user.'.$a->id)->assertOk();
        $this->authorize($a, 'user.'.$b->id)->assertForbidden();
    }

    public function test_guests_cannot_authorize_channels(): void
    {
        [, , $c] = $this->connectedPair();

        $this->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-conversation.'.$c->id])
            ->assertRedirect();
    }

    public function test_a_sent_message_is_broadcast_with_its_payload_after_the_outbox_relays_it(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        Event::fake([MessageSentBroadcast::class, UnreadCountBroadcast::class, ConversationReadBroadcast::class]);

        $this->actingAs($a)->postJson(route('messages.store', $c), ['body' => 'Hello <b>Bruno</b>'])->assertCreated();
        Event::assertNotDispatched(MessageSentBroadcast::class);

        Artisan::call('outbox:relay');

        $message = Message::query()->where('conversation_id', $c->id)->sole();
        Event::assertDispatched(MessageSentBroadcast::class, function (MessageSentBroadcast $e) use ($c, $a, $message): bool {
            $this->assertSame(['private-conversation.'.$c->id], array_map('strval', $e->broadcastOn()));
            $this->assertSame('message.sent', $e->broadcastAs());
            $this->assertSame('broadcast', $e->queue);
            $this->assertTrue($e->afterCommit);
            $payload = $e->broadcastWith();
            $this->assertSame($message->id, $payload['message']['id']);
            $this->assertSame($a->id, $payload['message']['sender_id']);
            $this->assertStringNotContainsString('<b>', $payload['message']['html']);

            return $payload['conversation_id'] === $c->id;
        });
        Event::assertDispatched(UnreadCountBroadcast::class, fn (UnreadCountBroadcast $e): bool => $e->userId === $b->id
            && $e->unread === 1
            && array_map('strval', $e->broadcastOn()) === ['private-user.'.$b->id]);

        // Relaying again is idempotent: nothing is broadcast twice.
        Artisan::call('outbox:relay');
        Event::assertDispatchedTimes(MessageSentBroadcast::class, 1);
    }

    public function test_reading_a_conversation_broadcasts_a_read_receipt_and_the_new_unread_count(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        $mine = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $a->id]);
        Event::fake([MessageSentBroadcast::class, UnreadCountBroadcast::class, ConversationReadBroadcast::class]);

        $this->actingAs($b)->getJson(route('messages.poll', [$c, 'after' => 0]))->assertOk();
        Artisan::call('outbox:relay');

        Event::assertDispatched(ConversationReadBroadcast::class, fn (ConversationReadBroadcast $e): bool => $e->broadcastWith() === [
            'conversation_id' => $c->id, 'reader_id' => $b->id, 'seen_id' => $mine->id,
        ] && $e->broadcastAs() === 'conversation.read');
        Event::assertDispatched(UnreadCountBroadcast::class, fn (UnreadCountBroadcast $e): bool => $e->userId === $b->id && $e->unread === 0);
    }

    public function test_broadcasts_are_queued_on_the_broadcast_queue_only_after_commit(): void
    {
        [$a, , $c] = $this->connectedPair();
        Queue::fake();

        try {
            DB::transaction(function () use ($c, $a): void {
                event(new MessageSentBroadcast($c->id, 1, $a->id, 'x', now()->toIso8601String()));
                throw new RuntimeException('roll back');
            });
        } catch (RuntimeException) {
        }
        Queue::assertNothingPushed();

        DB::transaction(function () use ($c, $a): void {
            event(new MessageSentBroadcast($c->id, 2, $a->id, 'x', now()->toIso8601String()));
            Queue::assertNothingPushed();
        });
        Queue::assertPushedOn('broadcast', BroadcastEvent::class);
    }

    public function test_the_poll_endpoint_still_works_as_the_fallback(): void
    {
        [$a, $b, $c] = $this->connectedPair();
        $new = Message::factory()->create(['conversation_id' => $c->id, 'sender_id' => $b->id]);

        $this->actingAs($a)->getJson(route('messages.poll', [$c, 'after' => 0]))
            ->assertOk()->assertJsonPath('messages.0.id', $new->id)->assertJsonPath('unread', 0);
    }

    public function test_conversation_page_opts_into_realtime(): void
    {
        [$a, , $c] = $this->connectedPair();

        $this->actingAs($a)->get(route('messages.show', $c))
            ->assertOk()
            ->assertSee('data-conversation-id="'.$c->id.'"', false)
            ->assertSee('data-poll-url', false)
            ->assertSee("listenForWhisper('typing'", false);
    }
}
