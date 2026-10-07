<?php

declare(strict_types=1);

namespace Infrastructure\Analytics\Console;

use Application\Analytics\Rollup;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Rebuilds the analytics_daily_* read models (scheduled nightly; also used for backfills). */
final class RollupAnalytics extends Command
{
    protected $signature = 'analytics:rollup
        {--date= : One day to rebuild (Y-m-d)}
        {--from= : First day of a backfill range (Y-m-d)}
        {--to= : Last day of a backfill range (Y-m-d, default yesterday)}';

    protected $description = 'Roll membership, governance, network and API activity up into daily analytics tables';

    public function handle(Rollup $rollup): int
    {
        if ($this->option('date')) {
            $from = $to = Carbon::parse((string) $this->option('date'));
        } else {
            $to = Carbon::parse((string) ($this->option('to') ?: now()->subDay()->toDateString()));
            $from = $this->option('from')
                ? Carbon::parse((string) $this->option('from'))
                : $to->copy()->subDays(max(0, (int) config('analytics.rollup_lookback_days', 3) - 1));
        }

        if ($from->gt($to)) {
            $this->error('--from must be on or before --to.');

            return self::INVALID;
        }

        // Today is included too when asked for explicitly, so the dashboard can show a live partial day.
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $rollup->run($day->copy());
        }

        $this->info(sprintf('Rolled up %s to %s.', $from->toDateString(), $to->toDateString()));

        return self::SUCCESS;
    }
}
