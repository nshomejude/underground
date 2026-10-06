<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** One page of a member's open conversations, newest activity first. Returns LengthAwarePaginator<ConversationListItem>. */
final readonly class ListConversations
{
    public function __construct(
        public int $userId,
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}
