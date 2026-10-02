<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use Application\Messaging\Commands\EnsureConversationForConnection;
use Domain\Network\Services\ConversationOpener;
use Shared\Bus\CommandBus;

/** Delegates to the messaging context, which owns conversations. */
final class MessagingConversationOpener implements ConversationOpener
{
    public function __construct(private readonly CommandBus $commands) {}

    public function openFor(int $connectionId): void
    {
        $this->commands->dispatch(new EnsureConversationForConnection($connectionId));
    }
}
