<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Application\Messaging\Support\UnreadCountCache;
use Domain\Messaging\Events\MessageSent;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\Repositories\MessageRepository;
use Shared\Outbox\Outbox;

final readonly class SendMessageHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessageRepository $messages,
        private MessagingPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(SendMessage $command): int
    {
        $conversation = $this->conversations->find($command->conversationId) ?? throw MessagingRuleViolation::notFound();

        $this->policy->assertCanAccess($conversation, $command->senderId);
        $this->policy->assertCanSend($conversation, $command->senderId);

        $body = $this->policy->normaliseBody($command->body);

        $this->policy->assertNotRepeated($this->messages->countIdentical(
            $conversation->id,
            $command->senderId,
            $body,
            now()->subMinutes(MessagingPolicy::REPEAT_WINDOW_MINUTES),
        ));

        $message = $this->messages->add($conversation->id, $command->senderId, $body);
        $this->conversations->recordActivity($conversation->id, $message->createdAt);
        UnreadCountCache::forget($conversation->otherParty($command->senderId));

        $this->outbox->record(new MessageSent(
            messageId: $message->id,
            conversationId: $conversation->id,
            senderId: $command->senderId,
            recipientId: $conversation->otherParty($command->senderId),
            sentAt: $message->createdAt->format(DATE_ATOM),
            length: mb_strlen($body),
        ));

        return $message->id;
    }
}
