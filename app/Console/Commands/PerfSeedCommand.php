<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Perf\LargeScaleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bulk-generate realistic data volume for performance testing (PostgreSQL only).
 *
 *   php artisan migrate:fresh --seed            # reference data (tiers, sectors, chart of accounts)
 *   php artisan perf:seed --users=200000        # ~2M connections, ~5M messages, ~4M votes, dues/payments/ledger
 */
final class PerfSeedCommand extends Command
{
    protected $signature = 'perf:seed
        {--users=200000 : Registered users to generate (everything else scales from this)}
        {--connections-per-user=10 : Connections per user}
        {--messages-per-user=25 : Messages per user}
        {--motions=40 : Governance motions}
        {--api-tokens=1000 : Sanctum tokens for k6 API traffic}
        {--chunk=250000 : Rows per INSERT ... SELECT batch}
        {--force : Allow running outside local/testing/perf environments}';

    protected $description = 'Bulk-insert large-scale synthetic data for performance testing (PostgreSQL only)';

    public function handle(): int
    {
        if (! $this->option('force') && ! app()->environment(['local', 'testing', 'perf'])) {
            $this->error('Refusing to run outside local/testing/perf without --force.');

            return self::FAILURE;
        }

        if (DB::getDriverName() !== 'pgsql') {
            $this->error('perf:seed requires the pgsql connection.');

            return self::FAILURE;
        }

        $seeder = new LargeScaleSeeder;
        $seeder->users = max(1000, (int) $this->option('users'));
        $seeder->connectionsPerUser = max(1, min(30, (int) $this->option('connections-per-user')));
        $seeder->messagesPerUser = max(0, (int) $this->option('messages-per-user'));
        $seeder->motions = max(5, (int) $this->option('motions'));
        $seeder->apiTokens = max(0, (int) $this->option('api-tokens'));
        $seeder->chunk = max(10_000, (int) $this->option('chunk'));
        $seeder->log = fn (string $line) => $this->line($line);

        $this->info(sprintf('Seeding %s users into %s ...', number_format($seeder->users), DB::connection()->getDatabaseName()));
        $t = microtime(true);
        $seeder->run();
        $this->info(sprintf('Done in %.1fs.', microtime(true) - $t));

        foreach (['users', 'member_profiles', 'companies', 'connections', 'conversations', 'messages', 'votes', 'dues_invoices', 'payment_intents', 'ledger_lines', 'revenue_allocations'] as $table) {
            $this->line(sprintf('  %-22s %12s', $table, number_format((int) DB::selectOne('SELECT reltuples::bigint AS n FROM pg_class WHERE relname = ?', [$table])->n)));
        }

        return self::SUCCESS;
    }
}
