<?php

declare(strict_types=1);

namespace Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ListFailedOutboxEvents extends Command
{
    protected $signature = 'outbox:failed {--limit=100 : Max rows to show}';

    protected $description = 'List outbox events that exhausted their attempts';

    public function handle(): int
    {
        $rows = DB::table('outbox_events')->whereNotNull('failed_at')
            ->orderBy('seq')->limit((int) $this->option('limit'))
            ->get(['seq', 'type', 'aggregate_type', 'aggregate_id', 'attempts', 'failed_at', 'last_error']);

        if ($rows->isEmpty()) {
            $this->components->info('No failed outbox events.');

            return self::SUCCESS;
        }

        $this->table(
            ['Seq', 'Type', 'Aggregate', 'Attempts', 'Failed at', 'Last error'],
            $rows->map(fn (object $row): array => [
                $row->seq,
                $row->type,
                $row->aggregate_type.':'.$row->aggregate_id,
                $row->attempts,
                $row->failed_at,
                mb_strimwidth((string) $row->last_error, 0, 120, '...'),
            ])->all(),
        );

        return self::SUCCESS;
    }
}
