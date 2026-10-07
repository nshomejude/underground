<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Application\Messaging\Support\UnreadCountCache;
use Domain\Messaging\Events\ConversationRead;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\Repositories\MessageRepository;
use Shared\Outbox\Outbox;

final readonly class MarkConversationReadHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessageRepository $messages,
        private MessagingPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(MarkConversationRead $command): int
    {
        $conversation = $this->conversations->find($command->conversationId) ?? throw MessagingRuleViolation::notFound();

        $this->policy->assertCanAccess($conversation, $command->viewerId);

        $count = $this->messages->markRead($conversation->id, $command->viewerId);
        UnreadCountCache::forget($command->viewerId);

        if ($count > 0) {
            $this->outbox->record(new ConversationRead(
                conversationId: $conversation->id,
                readerId: $command->viewerId,
                otherPartyId: $conversation->otherParty($command->viewerId),
                seenMessageId: $this->messages->latestIdFromOtherParty($conversation->id, $command->viewerId),
                count: $count,
            ));
        }

        return $count;
    }
}
