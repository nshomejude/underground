<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionCertificates;
use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\PetitionClosed;
use Domain\Petitions\PetitionOutcome;

final class ClosePetitionHandler
{
    public function __construct(
        private readonly PetitionJournal $journal,
        private readonly PetitionCertificates $certificates,
    ) {}

    public function __invoke(ClosePetition $command): ?string
    {
        $row = PetitionJournal::lock($command->petitionId);
        $petition = $row->toDomain();

        if ($command->onlyIfDue && ! $petition->isDue(now()->toDateTimeImmutable())) {
            return null;
        }

        $outcome = $petition->close();
        $row->absorb($petition)->forceFill(['closed_at' => now()])->save();

        $this->journal->record($row, $command->actorId, 'closed', $outcome->value, new PetitionClosed(
            (string) $row->id, $command->actorId !== null ? (string) $command->actorId : null,
            ['petition_id' => (string) $row->id, 'signatures' => $row->signatures_count, 'outcome' => $outcome->value],
        ));

        if ($outcome === PetitionOutcome::Succeeded) {
            $this->certificates->issueRecord($row, $command->actorId);
        }

        return $outcome->value;
    }
}
