<?php

declare(strict_types=1);

namespace Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune {--hours=24 : Keep keys younger than this}';

    protected $description = 'Delete idempotency keys older than the retention window';

    public function handle(): int
    {
        $deleted = DB::table('idempotency_keys')
            ->where('created_at', '<', now()->subHours((int) $this->option('hours')))
            ->delete();

        $this->components->info("Pruned {$deleted} idempotency key(s).");

        return self::SUCCESS;
    }
}
