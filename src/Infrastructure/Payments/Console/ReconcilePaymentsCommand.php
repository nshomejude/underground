<?php

declare(strict_types=1);

namespace Infrastructure\Payments\Console;

use Application\Payments\Commands\ReconcilePayments;
use Illuminate\Console\Command;
use Shared\Bus\CommandBus;

final class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile {--limit=500 : Maximum intents to examine}';

    protected $description = 'Re-query the provider for payments stuck in pending/processing.';

    public function handle(CommandBus $commands): int
    {
        $count = $commands->dispatch(new ReconcilePayments(max(1, (int) $this->option('limit'))));
        $this->info("Examined {$count} open payment(s).");

        return self::SUCCESS;
    }
}
