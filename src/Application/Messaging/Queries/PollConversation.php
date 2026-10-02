<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** Messages newer than `$afterId` (up to 100), the other side's read position and the viewer's unread total. Returns ConversationPoll. */
final readonly class PollConversation
{
    public function __construct(
        public int $conversationId,
        public int $viewerId,
        public int $afterId = 0,
    ) {}
}
