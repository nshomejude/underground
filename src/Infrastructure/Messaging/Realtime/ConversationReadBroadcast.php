<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use Illuminate\Broadcasting\PrivateChannel;

/** Read receipt: `reader_id` has seen the other party's messages up to `seen_id`. */
final class ConversationReadBroadcast extends MessageBroadcast
{
    public function __construct(
        public readonly int $conversationId,
        public readonly int $readerId,
        public readonly int $seenId,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [self::conversationChannel($this->conversationId)];
    }

    public function broadcastAs(): string
    {
        return 'conversation.read';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'reader_id' => $this->readerId, 'seen_id' => $this->seenId];
    }
}
