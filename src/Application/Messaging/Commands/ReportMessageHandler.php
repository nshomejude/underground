<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Domain\Messaging\Events\MessageReported;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\Repositories\MessageRepository;
use Shared\Outbox\Outbox;

final readonly class ReportMessageHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessageRepository $messages,
        private MessagingPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(ReportMessage $command): void
    {
        $conversation = $this->conversations->find($command->conversationId) ?? throw MessagingRuleViolation::notFound();

        $this->policy->assertCanAccess($conversation, $command->reporterId);

        $message = $this->messages->find($command->messageId);

        if ($message === null || $message->conversationId !== $conversation->id) {
            throw MessagingRuleViolation::messageNotFound();
        }

        $this->policy->assertCanReport($command->reporterId, $message->senderId);

        $reason = $this->policy->cleanReason($command->reason);
        $this->messages->markReported($message->id, $command->reporterId, $reason);

        $this->outbox->record(new MessageReported(
            messageId: $message->id,
            conversationId: $conversation->id,
            reporterId: $command->reporterId,
            senderId: $message->senderId,
            hasReason: $reason !== null,
        ));
    }
}
