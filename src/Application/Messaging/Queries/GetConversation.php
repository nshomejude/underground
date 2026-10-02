<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** The thread page: the conversation, the other member, recent messages and read state. Returns ConversationThread. */
final readonly class GetConversation
{
    public function __construct(
        public int $conversationId,
        public int $viewerId,
        public int $limit = 200,
    ) {}
}
