<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionCertificates;
use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\PetitionDelivered;
use Domain\Shared\Exceptions\RuleViolation;

final class DeliverPetitionHandler
{
    public function __construct(
        private readonly PetitionJournal $journal,
        private readonly PetitionCertificates $certificates,
    ) {}

    public function __invoke(DeliverPetition $command): void
    {
        $note = trim($command->note);

        if ($note === '') {
            throw RuleViolation::invalid('Describe how and to whom the petition was delivered.', 'note');
        }

        $row = PetitionJournal::lock($command->petitionId);
        $petition = $row->toDomain();
        $petition->deliver();

        $row->absorb($petition)->forceFill(['delivered_at' => now(), 'delivery_note' => mb_substr($note, 0, 2000)])->save();

        $this->journal->record($row, $command->adminId, 'delivered', $note, new PetitionDelivered(
            (string) $row->id, (string) $command->adminId,
            ['petition_id' => (string) $row->id, 'delivered_at' => $row->delivered_at?->toIso8601String()],
        ));

        // Normally issued at close; make sure the record exists before it is handed over.
        $this->certificates->issueRecord($row, $command->adminId);
    }
}
