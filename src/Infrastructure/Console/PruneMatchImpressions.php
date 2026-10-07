<?php

declare(strict_types=1);

namespace Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes match impressions past the retention window, in bounded batches. */
final class PruneMatchImpressions extends Command
{
    protected $signature = 'matchmaking:prune-impressions {--days= : Keep this many days (default: config matchmaking.impression_retention_days)}';

    protected $description = 'Delete match impressions older than the retention window';

    public function handle(): int
    {
        $days = max(30, (int) ($this->option('days') ?? config('matchmaking.impression_retention_days', 400)));
        $cutoff = now()->subDays($days);
        $total = 0;

        do {
            $ids = DB::table('match_impressions')->where('shown_at', '<', $cutoff)->orderBy('id')->limit(5000)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : DB::table('match_impressions')->whereIn('id', $ids->all())->delete();
            $total += $deleted;
        } while ($deleted > 0);

        $this->info("Pruned {$total} match impressions older than {$days} days.");

        return self::SUCCESS;
    }
}
