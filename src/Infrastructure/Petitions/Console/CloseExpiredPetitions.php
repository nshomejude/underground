<?php

declare(strict_types=1);

namespace Infrastructure\Petitions\Console;

use Application\Petitions\Commands\ClosePetition;
use Domain\Petitions\PetitionStatus;
use Illuminate\Console\Command;
use Infrastructure\Petitions\Models\PetitionModel;
use Shared\Bus\CommandBus;
use Throwable;

/** Closes every open petition past its deadline (one transaction each); scheduled every five minutes. */
final class CloseExpiredPetitions extends Command
{
    protected $signature = 'petitions:close-expired {--limit=200}';

    protected $description = 'Close open petitions whose deadline has passed and issue certificates for the successful ones';

    public function handle(CommandBus $bus): int
    {
        $ids = PetitionModel::query()->where('status', PetitionStatus::Open->value)
            ->where('closes_at', '<=', now())->orderBy('closes_at')
            ->limit(max(1, (int) $this->option('limit')))->pluck('id');

        $closed = 0;

        foreach ($ids as $id) {
            try {
                if ($bus->dispatch(new ClosePetition((int) $id, null, onlyIfDue: true)) !== null) {
                    $closed++;
                }
            } catch (Throwable $e) {
                report($e);
                $this->error("Petition {$id}: {$e->getMessage()}");
            }
        }

        $this->info("Closed {$closed} petition(s).");

        return self::SUCCESS;
    }
}
