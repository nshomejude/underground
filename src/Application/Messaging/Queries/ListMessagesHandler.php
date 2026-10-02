<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Message;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;

final readonly class ListMessagesHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessagingPolicy $policy,
    ) {}

    /** @return array{messages: list<MessageView>, hasMore: bool} */
    public function __invoke(ListMessages $query): array
    {
        $ref = $this->conversations->find($query->conversationId) ?? throw MessagingRuleViolation::notFound();
        $this->policy->assertCanAccess($ref, $query->viewerId);

        $builder = Message::query()->where('conversation_id', $ref->id);

        if ($query->afterId !== null) {
            $builder->where('id', '>', $query->afterId)->orderBy('id');
        } else {
            $builder->when($query->beforeId !== null, fn ($q) => $q->where('id', '<', $query->beforeId))->orderByDesc('id');
        }

        $rows = $builder->limit($query->limit + 1)->get();
        $hasMore = $rows->count() > $query->limit;

        return [
            'messages' => $rows->take($query->limit)->map(fn (Message $m) => MessageView::from($m, $query->viewerId))->values()->all(),
            'hasMore' => $hasMore,
        ];
    }
}
