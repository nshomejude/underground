<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Application\Verification\Commands\PurgeExpiredVerifications;
use Illuminate\Console\Command;
use Shared\Bus\CommandBus;

final class PurgeVerificationFiles extends Command
{
    protected $signature = 'verification:purge';

    protected $description = 'Delete verification files past retention and mark lapsed approvals as expired';

    public function handle(CommandBus $bus): int
    {
        $r = $bus->dispatch(new PurgeExpiredVerifications);
        $this->info("Expired {$r['expired']}, purged {$r['purged']}, stripped {$r['stripped']}.");

        return self::SUCCESS;
    }
}
