<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use App\Models\Connection;
use App\Services\ConversationService;
use Domain\Network\Services\ConversationOpener;

/** Delegates to the messaging side, which owns conversations. */
final class MessagingConversationOpener implements ConversationOpener
{
    public function __construct(private readonly ConversationService $conversations) {}

    public function openFor(int $connectionId): void
    {
        $connection = Connection::query()->find($connectionId);

        if ($connection !== null) {
            $this->conversations->ensureFor($connection);
        }
    }
}
