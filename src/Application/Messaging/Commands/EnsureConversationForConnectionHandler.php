<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Domain\Messaging\Repositories\ConversationRepository;

final readonly class EnsureConversationForConnectionHandler
{
    public function __construct(private ConversationRepository $conversations) {}

    public function __invoke(EnsureConversationForConnection $command): int
    {
        return $this->conversations->ensureForConnection($command->connectionId);
    }
}
