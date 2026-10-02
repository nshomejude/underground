<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

use App\Models\Message;
use Carbon\CarbonInterface;

/** One message as a given viewer sees it. */
final readonly class MessageView
{
    public function __construct(
        public int $id,
        public int $conversationId,
        public int $senderId,
        public bool $mine,
        public string $body,
        public CarbonInterface $createdAt,
        public ?CarbonInterface $readAt,
    ) {}

    public static function from(Message $message, int $viewerId): self
    {
        return new self(
            id: (int) $message->id,
            conversationId: (int) $message->conversation_id,
            senderId: (int) $message->sender_id,
            mine: (int) $message->sender_id === $viewerId,
            body: (string) $message->body,
            createdAt: $message->created_at,
            readAt: $message->read_at,
        );
    }

    /** The shape the Blade thread and the polling script consume. @return array<string, mixed> */
    public function toWeb(): array
    {
        return [
            'id' => $this->id,
            'mine' => $this->mine,
            'html' => MessageFormatter::html($this->body),
            'at' => $this->createdAt->toIso8601String(),
            'time' => $this->createdAt->format('H:i'),
            'day' => $this->createdAt->format('j F Y'),
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversationId,
            'sender_id' => $this->senderId,
            'mine' => $this->mine,
            'body' => $this->body,
            'sent_at' => $this->createdAt->toIso8601String(),
            'read_at' => $this->readAt?->toIso8601String(),
        ];
    }
}
