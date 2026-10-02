<?php

declare(strict_types=1);

namespace Domain\Messaging\Repositories;

use DateTimeInterface;
use Domain\Messaging\ValueObjects\ConversationRef;

interface ConversationRepository
{
    public function find(int $conversationId): ?ConversationRef;

    /** Creates (once) the conversation that belongs to an accepted connection; returns its id. */
    public function ensureForConnection(int $connectionId): int;

    public function recordActivity(int $conversationId, DateTimeInterface $lastMessageAt): void;
}
