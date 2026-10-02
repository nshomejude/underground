<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\Repositories\MessageRepository;

final readonly class MarkConversationReadHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessageRepository $messages,
        private MessagingPolicy $policy,
    ) {}

    public function __invoke(MarkConversationRead $command): int
    {
        $conversation = $this->conversations->find($command->conversationId) ?? throw MessagingRuleViolation::notFound();

        $this->policy->assertCanAccess($conversation, $command->viewerId);

        return $this->messages->markRead($conversation->id, $command->viewerId);
    }
}
