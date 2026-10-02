<?php

declare(strict_types=1);

namespace Domain\Messaging\ValueObjects;

/** Unread, un-notified messages from one sender in one conversation, with the facts the digest rules need. */
final readonly class UnreadGroup
{
    /** @param list<int> $messageIds */
    public function __construct(
        public int $conversationId,
        public int $senderId,
        public int $recipientId,
        public array $messageIds,
        public bool $connectionAccepted,
        public bool $recipientCanBeEmailed,
        public bool $notifiedRecently,
    ) {}

    /** At most one digest per recipient per conversation per hour; never for closed conversations. */
    public function shouldNotify(): bool
    {
        return $this->connectionAccepted && $this->recipientCanBeEmailed && ! $this->notifiedRecently;
    }
}
