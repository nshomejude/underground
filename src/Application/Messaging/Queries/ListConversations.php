<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** A member's open conversations, newest activity first. Returns list<ConversationListItem>. */
final readonly class ListConversations
{
    public function __construct(public int $userId) {}
}
