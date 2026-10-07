<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use App\Models\Message;
use Application\Messaging\Queries\UnreadMessageCount;
use Application\Messaging\ViewModels\MessageFormatter;
use Domain\Messaging\Events\ConversationRead;
use Domain\Messaging\Events\MessageSent;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shared\Bus\QueryBus;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * Turns committed Messaging outbox events into websocket broadcasts. The broadcasts are
 * `afterCommit`, so they leave only once this listener's idempotency transaction commits.
 */
final class BroadcastMessagingActivity implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(private readonly Dispatcher $events, private readonly QueryBus $queries) {}

    public function handle(OutboxEventPublished $published): void
    {
        $type = $published->event->type();

        if ($type !== MessageSent::TYPE && $type !== ConversationRead::TYPE) {
            return;
        }

        $this->once($published, function (StoredEvent $event) use ($type): void {
            $type === MessageSent::TYPE ? $this->messageSent($event->payload()) : $this->conversationRead($event->payload());
        });
    }

    /** @param array<string, mixed> $payload */
    private function messageSent(array $payload): void
    {
        $message = Message::query()->find((int) $payload['message_id']);

        if ($message === null) {
            return;
        }

        $this->events->dispatch(new MessageSentBroadcast(
            conversationId: (int) $payload['conversation_id'],
            messageId: (int) $message->id,
            senderId: (int) $message->sender_id,
            html: MessageFormatter::html((string) $message->body),
            at: $message->created_at->toIso8601String(),
        ));

        $this->unreadChanged((int) $payload['recipient_id'], (int) $payload['conversation_id']);
    }

    /** @param array<string, mixed> $payload */
    private function conversationRead(array $payload): void
    {
        $this->events->dispatch(new ConversationReadBroadcast(
            conversationId: (int) $payload['conversation_id'],
            readerId: (int) $payload['reader_id'],
            seenId: (int) $payload['seen_message_id'],
        ));

        $this->unreadChanged((int) $payload['reader_id'], (int) $payload['conversation_id']);
    }

    private function unreadChanged(int $userId, int $conversationId): void
    {
        $this->events->dispatch(new UnreadCountBroadcast(
            userId: $userId,
            unread: (int) $this->queries->ask(new UnreadMessageCount($userId)),
            conversationId: $conversationId,
        ));
    }
}
