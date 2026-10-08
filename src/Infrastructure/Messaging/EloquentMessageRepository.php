<?php

declare(strict_types=1);

namespace Infrastructure\Messaging;

use App\Models\Conversation;
use App\Models\Message;
use DateTimeImmutable;
use DateTimeInterface;
use Domain\Messaging\Repositories\MessageRepository;
use Domain\Messaging\ValueObjects\StoredMessage;
use Domain\Messaging\ValueObjects\UnreadGroup;

final class EloquentMessageRepository implements MessageRepository
{
    private const DIGEST_BATCH = 500;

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

    /**
     * Streams the groups in batches of DIGEST_BATCH (conversation, sender) pairs, walked by
     * keyset so groups marked notified while iterating never shift the window. Each batch
     * costs four queries (pairs, their message ids, conversations with both parties, and the
     * "notified within the hour" pairs) instead of loading every unread message with its
     * relations and running one exists() per group.
     */
    public function unreadGroupsOlderThan(DateTimeInterface $olderThan): iterable
    {
        $floor = now()->subHours(max(1, (int) config('messaging.digest_max_age_hours', 48)));
        $pending = fn () => Message::query()->toBase()
            ->whereNull('read_at')
            ->whereNull('notified_at')
            ->where('created_at', '<=', $olderThan)
            ->where('created_at', '>=', $floor);

        $after = [0, 0];

        while (true) {
            [$lastConversation, $lastSender] = $after;
            $pairs = $pending()
                ->where(fn ($w) => $w->where('conversation_id', '>', $lastConversation)
                    ->orWhere(fn ($x) => $x->where('conversation_id', $lastConversation)->where('sender_id', '>', $lastSender)))
                ->groupBy('conversation_id', 'sender_id')
                ->orderBy('conversation_id')->orderBy('sender_id')
                ->limit(self::DIGEST_BATCH)
                ->get(['conversation_id', 'sender_id']);

            if ($pairs->isEmpty()) {
                return;
            }

            $last = $pairs->last();
            $after = [(int) $last->conversation_id, (int) $last->sender_id];
            $conversationIds = $pairs->pluck('conversation_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            $ids = [];
            $pending()->whereIn('conversation_id', $conversationIds)->orderBy('id')
                ->get(['id', 'conversation_id', 'sender_id'])
                ->each(function (object $m) use (&$ids): void {
                    $ids[$m->conversation_id.':'.$m->sender_id][] = (int) $m->id;
                });

            $conversations = Conversation::query()->with(['link.requester', 'link.addressee'])->findMany($conversationIds)->keyBy('id');

            $recent = [];
            Message::query()->toBase()
                ->whereIn('conversation_id', $conversationIds)
                ->where('notified_at', '>', now()->subHour())
                ->distinct()->get(['conversation_id', 'sender_id'])
                ->each(function (object $r) use (&$recent): void {
                    $recent[$r->conversation_id.':'.$r->sender_id] = true;
                });

            foreach ($pairs as $pair) {
                $key = $pair->conversation_id.':'.$pair->sender_id;
                $link = $conversations->get((int) $pair->conversation_id)?->link;
                if ($link === null || ! isset($ids[$key])) {
                    continue;
                }
                $recipient = (int) $link->requester_id === (int) $pair->sender_id ? $link->addressee : $link->requester;

                yield new UnreadGroup(
                    conversationId: (int) $pair->conversation_id,
                    senderId: (int) $pair->sender_id,
                    recipientId: (int) $recipient->id,
                    messageIds: $ids[$key],
                    connectionAccepted: $link->isAccepted(),
                    recipientCanBeEmailed: $recipient->hasVerifiedEmail(),
                    notifiedRecently: isset($recent[$key]),
                );
            }

            if ($pairs->count() < self::DIGEST_BATCH) {
                return;
            }
        }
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
