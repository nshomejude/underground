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
        parent::__construct();
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function aggregateType(): string
    {
        return 'message';
    }

    public function aggregateId(): string
    {
        return (string) $this->messageId;
    }

    public function actorId(): ?string
    {
        return (string) $this->reporterId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'message_id' => $this->messageId,
            'conversation_id' => $this->conversationId,
            'reporter_id' => $this->reporterId,
            'sender_id' => $this->senderId,
            'has_reason' => $this->hasReason,
        ];
    }
}
