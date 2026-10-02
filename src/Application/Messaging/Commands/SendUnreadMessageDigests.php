<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

/**
 * Scheduled sweep: email recipients about messages left unread for `$minutes` (default 10).
 * At most one email per recipient per conversation per hour, never with the message text.
 * Returns how many digests were sent.
 */
final readonly class SendUnreadMessageDigests
{
    public function __construct(public int $minutes = 10) {}
}
