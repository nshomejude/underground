<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Conversation;
use App\Models\Message;
use Application\Messaging\Support\OpenConversationIds;
use Application\Messaging\ViewModels\ConversationListItem;

final class ListConversationsHandler
{
    /** @return list<ConversationListItem> */
    public function __invoke(ListConversations $query): array
    {
        $conversations = Conversation::query()
            ->whereIn('id', OpenConversationIds::forUser($query->userId))
            ->with(['link.requester.profile', 'link.addressee.profile'])
            ->orderByRaw('last_message_at IS NULL')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        if ($conversations->isEmpty()) {
            return [];
        }

        $ids = $conversations->pluck('id');
        $lastIds = Message::query()->whereIn('conversation_id', $ids)->selectRaw('MAX(id) as id')->groupBy('conversation_id')->pluck('id');
        $last = Message::query()->whereIn('id', $lastIds)->get()->keyBy('conversation_id');
        $unread = Message::query()->whereIn('conversation_id', $ids)->whereNull('read_at')
            ->where('sender_id', '!=', $query->userId)->selectRaw('conversation_id, COUNT(*) as n')->groupBy('conversation_id')
            ->pluck('n', 'conversation_id');

        return $conversations->map(function (Conversation $c) use ($query, $last, $unread): ConversationListItem {
            $link = $c->link;

            return new ConversationListItem(
                id: (int) $c->id,
                other: $link->requester_id === $query->userId ? $link->addressee : $link->requester,
                lastMessage: $last->get($c->id),
                unread: (int) ($unread[$c->id] ?? 0),
            );
        })->all();
    }
}
