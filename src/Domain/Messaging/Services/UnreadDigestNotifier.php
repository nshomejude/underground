<?php

declare(strict_types=1);

namespace Domain\Messaging\Services;

use Domain\Messaging\ValueObjects\UnreadGroup;

/** Tells a recipient they have unread messages. Never carries the message text. */
interface UnreadDigestNotifier
{
    public function notify(UnreadGroup $group): void;
}
