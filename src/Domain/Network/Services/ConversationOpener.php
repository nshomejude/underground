<?php

declare(strict_types=1);

namespace Domain\Network\Services;

/** Opens (once) the private conversation that belongs to an accepted connection. Messaging owns what happens inside it. */
interface ConversationOpener
{
    public function openFor(int $connectionId): void;
}
