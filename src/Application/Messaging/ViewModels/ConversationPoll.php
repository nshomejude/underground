<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

final readonly class ConversationPoll
{
    /** @param list<MessageView> $messages */
    public function __construct(
        public array $messages,
        public int $seenId,
        public int $unread,
    ) {}
}
