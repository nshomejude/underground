<?php

declare(strict_types=1);

namespace Domain\Messaging\Events;

/** A message was stored. The text itself is never part of the event. */
final class MessageSent extends MessagingEvent
{
    public const TYPE = 'messaging.message.sent.v1';

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
        public readonly int $senderId,
        public readonly int $recipientId,
        public readonly string $sentAt,
        public readonly int $length,
    ) {
        parent::__construct((string) $conversationId, (string) $senderId, [
            'message_id' => $messageId,
            'conversation_id' => $conversationId,
            'sender_id' => $senderId,
            'recipient_id' => $recipientId,
            'sent_at' => $sentAt,
            'length' => $length,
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
