<?php

declare(strict_types=1);

namespace Infrastructure\Messaging;

use App\Models\Connection;
use App\Models\Conversation;
use DateTimeInterface;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\ValueObjects\ConversationRef;

final class EloquentConversationRepository implements ConversationRepository
{
    public function find(int $conversationId): ?ConversationRef
    {
        $conversation = Conversation::query()->with('link')->find($conversationId);

        if ($conversation === null || $conversation->link === null) {
            return null;
        }

        $link = $conversation->link;

        return new ConversationRef(
            id: (int) $conversation->id,
            connectionId: (int) $link->id,
            requesterId: (int) $link->requester_id,
            addresseeId: (int) $link->addressee_id,
            connectionStatus: (string) $link->status,
        );
    }

    public function ensureForConnection(int $connectionId): int
    {
        Connection::query()->findOrFail($connectionId);

        return (int) Conversation::query()->firstOrCreate(['connection_id' => $connectionId])->id;
    }

    public function recordActivity(int $conversationId, DateTimeInterface $lastMessageAt): void
    {
        Conversation::query()->whereKey($conversationId)->update(['last_message_at' => $lastMessageAt]);
    }
}
