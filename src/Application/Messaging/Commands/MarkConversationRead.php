<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

/** Mark everything the other party sent as read. Returns how many messages changed. */
final readonly class MarkConversationRead
{
    public function __construct(
        public int $conversationId,
        public int $viewerId,
    ) {}
}
