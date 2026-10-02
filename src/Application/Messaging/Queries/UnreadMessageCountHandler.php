<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Message;
use Application\Messaging\Support\OpenConversationIds;

final class UnreadMessageCountHandler
{
    public function __invoke(UnreadMessageCount $query): int
    {
        if ($query->userId === null) {
            return 0;
        }

        return Message::query()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $query->userId)
            ->whereIn('conversation_id', OpenConversationIds::forUser($query->userId))
            ->count();
    }
}
