<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

use App\Models\Message;
use App\Models\User;

/** One row of a member's conversation list. */
final readonly class ConversationListItem
{
    public function __construct(
        public int $id,
        public User $other,
        public ?Message $lastMessage,
        public int $unread,
    ) {}

    /** @return array<string, mixed> */
    public function toApi(int $viewerId): array
    {
        return [
            'id' => $this->id,
            'other_member' => ['id' => $this->other->id, 'name' => DisplayName::of($this->other)],
            'unread' => $this->unread,
            'last_message' => $this->lastMessage === null ? null : MessageView::from($this->lastMessage, $viewerId)->toApi(),
        ];
    }
}
