<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Application\Governance\Commands\AnnounceMotionLifecycle;
use Application\Governance\Commands\CloseDueMotions as CloseDueMotionsCommand;
use Illuminate\Console\Command;
use Shared\Bus\CommandBus;

final class CloseDueMotions extends Command
{
    protected $signature = 'votes:close-due';

    protected $description = 'Close motions past their closing time, and announce openings, closing-soon and outcomes';

    public function handle(CommandBus $commands): int
    {
        $closed = $commands->dispatch(new CloseDueMotionsCommand);
        $announced = $commands->dispatch(new AnnounceMotionLifecycle);

        $this->info("Closed {$closed}; opening notices {$announced['opened']}; reminders {$announced['reminders']}; outcome notices {$announced['outcomes']}.");

        return self::SUCCESS;
    }
}
