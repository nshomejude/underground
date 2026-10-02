<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

/** Send a text message inside a conversation. Returns the new message id. */
final readonly class SendMessage
{
    public function __construct(
        public int $conversationId,
        public int $senderId,
        public string $body,
    ) {}
}
