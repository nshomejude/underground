<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use Illuminate\Broadcasting\PrivateChannel;

/** A new message in `conversation.{id}`; `mine` is derived client-side from `sender_id`. */
final class MessageSentBroadcast extends MessageBroadcast
{
    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly int $senderId,
        public readonly string $html,
        public readonly string $at,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [self::conversationChannel($this->conversationId)];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'message' => ['id' => $this->messageId, 'sender_id' => $this->senderId, 'html' => $this->html, 'at' => $this->at],
        ];
    }
}
