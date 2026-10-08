<?php

declare(strict_types=1);

namespace Infrastructure\Payments\Console;

use Application\Payments\Commands\ExpireStalePayments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;

final class ExpireStalePaymentsCommand extends Command
{
    protected $signature = 'payments:expire {--limit=500 : Maximum intents to examine}';

    protected $description = 'Expire payments nobody approved in time (after one last provider check).';

    public function handle(CommandBus $commands): int
    {
        $count = $commands->dispatch(new ExpireStalePayments(max(1, (int) $this->option('limit'))));
        $this->info("Examined {$count} expired payment(s).");

        // Unauthenticated deliveries are only kept for a short forensic window.
        $pruned = DB::table('payment_webhook_receipts')
            ->where('signature_valid', false)
            ->where('created_at', '<', now()->subDays(max(1, (int) config('payments.invalid_receipt_retention_days', 30))))
            ->delete();
        $this->info("Pruned {$pruned} invalid webhook receipt(s).");

        return self::SUCCESS;
    }
}
