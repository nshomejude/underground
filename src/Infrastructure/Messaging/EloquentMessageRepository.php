<?php

declare(strict_types=1);

namespace Infrastructure\Messaging;

use App\Models\Message;
use DateTimeImmutable;
use DateTimeInterface;
use Domain\Messaging\Repositories\MessageRepository;
use Domain\Messaging\ValueObjects\StoredMessage;
use Domain\Messaging\ValueObjects\UnreadGroup;

final class EloquentMessageRepository implements MessageRepository
{
    public function find(int $messageId): ?StoredMessage
    {
        $message = Message::query()->find($messageId);

        return $message === null ? null : $this->toStored($message);
    }

    public function countIdentical(int $conversationId, int $senderId, string $body, DateTimeInterface $since): int
    {
        return Message::query()
            ->where('conversation_id', $conversationId)
            ->where('sender_id', $senderId)
            ->where('body', $body)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function add(int $conversationId, int $senderId, string $body): StoredMessage
    {
        return $this->toStored(Message::query()->create([
            'conversation_id' => $conversationId,
            'sender_id' => $senderId,
            'body' => $body,
        ]));
    }

    public function markRead(int $conversationId, int $viewerId): int
    {
        return Message::query()
            ->where('conversation_id', $conversationId)
            ->where('sender_id', '!=', $viewerId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function latestIdFromOtherParty(int $conversationId, int $viewerId): int
    {
        return (int) Message::query()
            ->where('conversation_id', $conversationId)
            ->where('sender_id', '!=', $viewerId)
            ->max('id');
    }

    public function markReported(int $messageId, int $reporterId, ?string $reason): void
    {
        Message::query()->whereKey($messageId)->update([
            'reported_at' => now(),
            'reported_by' => $reporterId,
            'report_reason' => $reason,
        ]);
    }

    public function unreadGroupsOlderThan(DateTimeInterface $olderThan): array
    {
        return Message::query()
            ->whereNull('read_at')
            ->whereNull('notified_at')
            ->where('created_at', '<=', $olderThan)
            ->with(['sender', 'conversation.link.requester', 'conversation.link.addressee'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Message $m) => $m->conversation_id.':'.$m->sender_id)
            ->map(function ($group): UnreadGroup {
                /** @var Message $first */
                $first = $group->first();
                $link = $first->conversation->link;
                $recipient = $link->otherParty($first->sender);

                return new UnreadGroup(
                    conversationId: (int) $first->conversation_id,
                    senderId: (int) $first->sender_id,
                    recipientId: (int) $recipient->id,
                    messageIds: $group->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    connectionAccepted: $link->isAccepted(),
                    recipientCanBeEmailed: $recipient->hasVerifiedEmail(),
                    notifiedRecently: Message::query()
                        ->where('conversation_id', $first->conversation_id)
                        ->where('sender_id', $first->sender_id)
                        ->where('notified_at', '>', now()->subHour())
                        ->exists(),
                );
            })
            ->values()
            ->all();
    }

    public function markNotified(array $messageIds): void
    {
        Message::query()->whereIn('id', $messageIds)->update(['notified_at' => now()]);
    }

    private function toStored(Message $message): StoredMessage
    {
        return new StoredMessage(
            id: (int) $message->id,
            conversationId: (int) $message->conversation_id,
            senderId: (int) $message->sender_id,
            createdAt: DateTimeImmutable::createFromInterface($message->created_at),
        );
    }
}
