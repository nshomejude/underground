<?php

declare(strict_types=1);

namespace Domain\Messaging\Repositories;

use DateTimeInterface;
use Domain\Messaging\ValueObjects\StoredMessage;
use Domain\Messaging\ValueObjects\UnreadGroup;

interface MessageRepository
{
    public function find(int $messageId): ?StoredMessage;

    public function countIdentical(int $conversationId, int $senderId, string $body, DateTimeInterface $since): int;

    public function add(int $conversationId, int $senderId, string $body): StoredMessage;

    /** Marks everything the other party sent as read; returns how many changed. */
    public function markRead(int $conversationId, int $viewerId): int;

    /** Highest id the other party (not `$viewerId`) has sent in the conversation, 0 when none. */
    public function latestIdFromOtherParty(int $conversationId, int $viewerId): int;

    public function markReported(int $messageId, int $reporterId, ?string $reason): void;

    /**
     * Unread, un-notified messages older than `$olderThan`, grouped per conversation and sender.
     *
     * @return list<UnreadGroup>
     */
    public function unreadGroupsOlderThan(DateTimeInterface $olderThan): array;

    /** @param list<int> $messageIds */
    public function markNotified(array $messageIds): void;
}
