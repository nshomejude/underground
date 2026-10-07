<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\MemberAccess;
use Application\Membership\Queries\ListMembershipTiers;
use Application\Messaging\ViewModels\ConversationThread;
use Application\Messaging\ViewModels\DisplayName;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;

final readonly class GetConversationHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessagingPolicy $policy,
        private ListConversationsHandler $list,
        private MemberAccess $access,
        private ListMembershipTiers $tiers,
    ) {}

    public function __invoke(GetConversation $query): ConversationThread
    {
        $ref = $this->conversations->find($query->conversationId) ?? throw MessagingRuleViolation::notFound();
        $this->policy->assertCanAccess($ref, $query->viewerId);

        $conversation = Conversation::query()->with('link')->findOrFail($ref->id);

        /** @var User $other */
        $other = $conversation->link->otherParty(User::query()->findOrFail($query->viewerId))->loadMissing('profile');
        $slug = $this->access->tierSlug($other);

        $messages = Message::query()->where('conversation_id', $ref->id)->orderByDesc('id')->limit($query->limit)->get()->reverse()->values();

        $seenId = (int) Message::query()
            ->where('conversation_id', $ref->id)
            ->where('sender_id', $query->viewerId)
            ->whereNotNull('read_at')
            ->max('id');

        return new ConversationThread(
            conversations: ($this->list)(new ListConversations($query->viewerId))->items(),
            conversation: $conversation,
            other: $other,
            otherName: DisplayName::of($other),
            tierName: $slug !== null ? $this->tiers->bySlug($slug)?->name : null,
            profileSlug: $other->profile?->slug,
            thread: $messages->map(fn (Message $m) => MessageView::from($m, $query->viewerId)->toWeb())->all(),
            seenId: $seenId,
        );
    }
}
