<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Message;
use Application\Messaging\Support\OpenConversationIds;
use Application\Messaging\ViewModels\ConversationPoll;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;

final readonly class PollConversationHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessagingPolicy $policy,
    ) {}

    public function __invoke(PollConversation $query): ConversationPoll
    {
        $ref = $this->conversations->find($query->conversationId) ?? throw MessagingRuleViolation::notFound();
        $this->policy->assertCanAccess($ref, $query->viewerId);

        $new = Message::query()->where('conversation_id', $ref->id)->where('id', '>', max(0, $query->afterId))
            ->orderBy('id')->limit(100)->get();

        $seenId = (int) Message::query()
            ->where('conversation_id', $ref->id)
            ->where('sender_id', $query->viewerId)
            ->whereNotNull('read_at')
            ->max('id');

        $unread = Message::query()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $query->viewerId)
            ->whereIn('conversation_id', OpenConversationIds::forUser($query->viewerId))
            ->count();

        return new ConversationPoll(
            messages: $new->map(fn (Message $m) => MessageView::from($m, $query->viewerId))->values()->all(),
            seenId: $seenId,
            unread: $unread,
        );
    }
}
