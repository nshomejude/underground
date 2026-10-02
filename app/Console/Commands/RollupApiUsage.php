<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Infrastructure\ApiProduct\Metering\UsageRollup;

final class RollupApiUsage extends Command
{
    protected $signature = 'api:usage-rollup {--date= : Day to roll up (Y-m-d); defaults to yesterday}';

    protected $description = 'Roll raw API usage up into daily per-key totals and prune old raw rows';

    public function handle(UsageRollup $rollup): int
    {
        $day = $this->option('date') ? CarbonImmutable::parse((string) $this->option('date')) : CarbonImmutable::yesterday();

        $rows = $rollup->rollUp($day);
        $pruned = $rollup->pruneRaw();
        $this->info("Rolled up {$day->toDateString()} into {$rows} rows; pruned {$pruned} raw rows.");

        return self::SUCCESS;
    }
}
