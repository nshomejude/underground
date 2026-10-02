<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

/** Networking calls this when a connection is accepted. Idempotent; returns the conversation id. */
final readonly class EnsureConversationForConnection
{
    public function __construct(public int $connectionId) {}
}
