<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Message;
use Application\Messaging\Support\OpenConversationIds;
use Application\Messaging\Support\UnreadCountCache;

final class UnreadMessageCountHandler
{
    public function __invoke(UnreadMessageCount $query): int
    {
        if ($query->userId === null) {
            return 0;
        }

        $userId = $query->userId;

        return UnreadCountCache::remember($userId, fn (): int => Message::query()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $userId)
            ->whereIn('conversation_id', OpenConversationIds::forUser($userId))
            ->count());
    }
}
