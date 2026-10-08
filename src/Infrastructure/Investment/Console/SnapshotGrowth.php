<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Console;

use Application\Investment\Support\GrowthSnapshots;
use Illuminate\Console\Command;

/** Rebuilds the partner-facing growth aggregates (scheduled from InvestmentServiceProvider). */
final class SnapshotGrowth extends Command
{
    protected $signature = 'investment:snapshot-growth';

    protected $description = 'Rebuild the disclosure-controlled growth aggregates served to partners';

    public function handle(GrowthSnapshots $snapshots): int
    {
        $this->info('Wrote '.$snapshots->rebuild().' growth snapshot(s).');

        return self::SUCCESS;
    }
}
