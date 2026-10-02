<?php

declare(strict_types=1);

namespace Domain\Messaging\ValueObjects;

/** What the domain needs to know about a conversation: who may talk, and whether the connection is still accepted. */
final readonly class ConversationRef
{
    public function __construct(
        public int $id,
        public int $connectionId,
        public int $requesterId,
        public int $addresseeId,
        public string $connectionStatus,
    ) {}

    public function hasParty(int $userId): bool
    {
        return $this->requesterId === $userId || $this->addresseeId === $userId;
    }

    /** The two parties may talk only while their connection is accepted (not blocked, withdrawn or pending). */
    public function isOpen(): bool
    {
        return $this->connectionStatus === 'accepted';
    }

    public function otherParty(int $userId): int
    {
        return $this->requesterId === $userId ? $this->addresseeId : $this->requesterId;
    }
}
