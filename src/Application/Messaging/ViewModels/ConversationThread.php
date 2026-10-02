<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

use App\Models\Conversation;
use App\Models\User;

/** Everything the thread page shows. */
final readonly class ConversationThread
{
    /**
     * @param  list<ConversationListItem>  $conversations
     * @param  list<array<string, mixed>>  $thread
     */
    public function __construct(
        public array $conversations,
        public Conversation $conversation,
        public User $other,
        public string $otherName,
        public ?string $tierName,
        public ?string $profileSlug,
        public array $thread,
        public int $seenId,
    ) {}

    /** @return array<string, mixed> */
    public function toViewData(): array
    {
        return [
            'conversations' => collect($this->conversations),
            'conversation' => $this->conversation,
            'other' => $this->other,
            'otherName' => $this->otherName,
            'tierName' => $this->tierName,
            'profileSlug' => $this->profileSlug,
            'thread' => $this->thread,
            'seenId' => $this->seenId,
        ];
    }
}
