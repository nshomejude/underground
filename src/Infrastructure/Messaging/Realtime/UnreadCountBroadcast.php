<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use Illuminate\Broadcasting\PrivateChannel;

/** A member's unread total changed (new message or read receipt) on `user.{id}`. */
final class UnreadCountBroadcast extends MessageBroadcast
{
    public function __construct(
        public readonly int $userId,
        public readonly int $unread,
        public readonly int $conversationId,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [self::userChannel($this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'unread.changed';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['unread' => $this->unread, 'conversation_id' => $this->conversationId];
    }
}
