<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Application\Messaging\Commands\SendUnreadMessageDigests;
use Illuminate\Console\Command;
use Shared\Bus\CommandBus;

/**
 * Emails a recipient when messages have sat unread for 10 minutes: at most one
 * email per recipient per conversation per hour, never with the message text.
 */
final class NotifyUnreadMessages extends Command
{
    protected $signature = 'messages:notify-unread';

    protected $description = 'Email members about messages left unread for 10 minutes';

    public function handle(CommandBus $commands): int
    {
        $sent = $commands->dispatch(new SendUnreadMessageDigests);

        $this->info("Sent {$sent} unread-message digest(s).");

        return self::SUCCESS;
    }
}
