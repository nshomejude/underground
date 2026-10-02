<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/**
 * A page of messages for the API. With `$afterId` (polling): messages newer than it, oldest first.
 * Otherwise newest first, continuing before `$beforeId`. Returns array{messages: list<MessageView>, hasMore: bool}.
 */
final readonly class ListMessages
{
    public function __construct(
        public int $conversationId,
        public int $viewerId,
        public int $limit = 25,
        public ?int $beforeId = null,
        public ?int $afterId = null,
    ) {}
}
