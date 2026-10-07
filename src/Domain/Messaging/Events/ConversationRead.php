<?php

declare(strict_types=1);

namespace Domain\Messaging\Events;

/** A party read the other party's messages up to (and including) `seen_message_id`. */
final class ConversationRead extends MessagingEvent
{
    public const TYPE = 'messaging.conversation.read.v1';

    public function __construct(
        public readonly int $conversationId,
        public readonly int $readerId,
        public readonly int $otherPartyId,
        public readonly int $seenMessageId,
        public readonly int $count,
    ) {
        parent::__construct((string) $conversationId, (string) $readerId, [
            'conversation_id' => $conversationId,
            'reader_id' => $readerId,
            'other_party_id' => $otherPartyId,
            'seen_message_id' => $seenMessageId,
            'count' => $count,
        ]);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function aggregateType(): string
    {
        return 'conversation';
    }
}
