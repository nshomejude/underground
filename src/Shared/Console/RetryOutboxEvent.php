<?php

declare(strict_types=1);

namespace Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RetryOutboxEvent extends Command
{
    protected $signature = 'outbox:retry {seq : The seq of the failed outbox row}';

    protected $description = 'Put a failed outbox event back in line for the relay';

    public function handle(): int
    {
        $updated = DB::table('outbox_events')
            ->where('seq', (int) $this->argument('seq'))
            ->whereNotNull('failed_at')->whereNull('published_at')
            ->update(['failed_at' => null, 'attempts' => 0, 'available_at' => null]);

        if ($updated === 0) {
            $this->components->error('No failed outbox event with that seq.');

            return self::FAILURE;
        }

        $this->components->info('Outbox event queued for the next relay.');

        return self::SUCCESS;
    }
}
