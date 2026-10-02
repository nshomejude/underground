<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

use App\Models\Message;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;

final readonly class GetMessageHandler
{
    public function __construct(
        private ConversationRepository $conversations,
        private MessagingPolicy $policy,
    ) {}

    public function __invoke(GetMessage $query): MessageView
    {
        $message = Message::query()->find($query->messageId) ?? throw MessagingRuleViolation::messageNotFound();
        $ref = $this->conversations->find((int) $message->conversation_id) ?? throw MessagingRuleViolation::notFound();
        $this->policy->assertCanAccess($ref, $query->viewerId);

        return MessageView::from($message, $query->viewerId);
    }
}
