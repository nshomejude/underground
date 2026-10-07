<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\PetitionOpened;
use Domain\Petitions\Events\PetitionRejected;
use Domain\Shared\Exceptions\RuleViolation;

final class ModeratePetitionHandler
{
    public function __construct(private readonly PetitionJournal $journal) {}

    public function __invoke(ModeratePetition $command): void
    {
        $row = PetitionJournal::lock($command->petitionId);
        $petition = $row->toDomain();
        $note = $command->note !== null && trim($command->note) !== '' ? trim($command->note) : null;

        if ($command->approve) {
            $petition->approve(now()->toDateTimeImmutable());
            $row->absorb($petition)->forceFill(['opened_at' => now(), 'moderated_by' => $command->adminId, 'moderation_note' => $note])->save();

            $this->journal->record($row, $command->adminId, 'approved', $note, new PetitionOpened(
                (string) $row->id, (string) $command->adminId,
                ['petition_id' => (string) $row->id, 'member_id' => $row->created_by],
            ));

            return;
        }

        if ($note === null) {
            throw RuleViolation::invalid('Give the author a reason for the rejection.', 'note');
        }

        $petition->reject();
        $row->absorb($petition)->forceFill(['moderated_by' => $command->adminId, 'moderation_note' => $note])->save();

        $this->journal->record($row, $command->adminId, 'rejected', $note, new PetitionRejected(
            (string) $row->id, (string) $command->adminId,
            ['petition_id' => (string) $row->id, 'member_id' => $row->created_by, 'reason' => $note],
        ));
    }
}
