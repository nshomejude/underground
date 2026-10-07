<?php

declare(strict_types=1);

namespace Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retention for audit_logs (one row per bus command, the fastest-growing table).
 * Deletes in id-ordered batches so each statement holds its locks briefly and
 * vacuum keeps up. Monthly partitioning is the long-term plan: see
 * docs/runbooks/audit-and-usage-retention.md.
 */
final class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune
        {--days= : Keep rows younger than this many days (default: config audit.retention_days)}
        {--batch=10000 : Rows deleted per statement}';

    protected $description = 'Delete audit log rows older than the retention window, in batches';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('audit.retention_days', 400));
        $batch = max(1, (int) $this->option('batch'));
        $cutoff = now()->subDays(max(1, $days));
        $deleted = 0;

        do {
            $ids = DB::table('audit_logs')->where('created_at', '<', $cutoff)->orderBy('id')->limit($batch)->pluck('id');
            $n = $ids->isEmpty() ? 0 : DB::table('audit_logs')->whereIn('id', $ids->all())->delete();
            $deleted += $n;
        } while ($n === $batch);

        $this->components->info("Pruned {$deleted} audit log row(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
