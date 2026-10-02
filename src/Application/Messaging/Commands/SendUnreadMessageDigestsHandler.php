<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

use Domain\Messaging\Repositories\MessageRepository;
use Domain\Messaging\Services\UnreadDigestNotifier;

final readonly class SendUnreadMessageDigestsHandler
{
    public function __construct(
        private MessageRepository $messages,
        private UnreadDigestNotifier $notifier,
    ) {}

    public function __invoke(SendUnreadMessageDigests $command): int
    {
        $sent = 0;

        foreach ($this->messages->unreadGroupsOlderThan(now()->subMinutes($command->minutes)) as $group) {
            if (! $group->shouldNotify()) {
                continue;
            }

            $this->notifier->notify($group);
            $this->messages->markNotified($group->messageIds);
            $sent++;
        }

        return $sent;
    }
}
