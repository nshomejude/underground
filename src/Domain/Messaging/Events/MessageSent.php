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
        parent::__construct();
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function aggregateType(): string
    {
        return 'conversation';
    }

    public function aggregateId(): string
    {
        return (string) $this->conversationId;
    }

    public function actorId(): ?string
    {
        return (string) $this->senderId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'message_id' => $this->messageId,
            'conversation_id' => $this->conversationId,
            'sender_id' => $this->senderId,
            'recipient_id' => $this->recipientId,
            'sent_at' => $this->sentAt,
            'length' => $this->length,
        ];
    }
}
