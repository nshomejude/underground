<?php

declare(strict_types=1);

namespace Domain\Messaging\Events;

/** A member reported a message for staff review. */
final class MessageReported extends MessagingEvent
{
    public const TYPE = 'messaging.message.reported.v1';

    public function __construct(
        public readonly int $messageId,
        public readonly int $conversationId,
        public readonly int $reporterId,
        public readonly int $senderId,
        public readonly bool $hasReason,
    ) {
        parent::__construct((string) $messageId, (string) $reporterId, [
            'message_id' => $messageId,
            'conversation_id' => $conversationId,
            'reporter_id' => $reporterId,
            'sender_id' => $senderId,
            'has_reason' => $hasReason,
        ]);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function aggregateType(): string
    {
        return 'message';
    }
}
