<?php

declare(strict_types=1);

namespace Application\Petitions\Support;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Petitions\Models\PetitionModel;
use Shared\Events\DomainEvent;
use Shared\Outbox\Outbox;

/** Writes the audit trail of a petition: the domain event (outbox) plus a history row, same transaction. */
final class PetitionJournal
{
    public function __construct(private readonly Outbox $outbox) {}

    public function record(PetitionModel $petition, ?int $actorId, string $action, ?string $note, DomainEvent ...$events): void
    {
        DB::table('petition_history')->insert([
            'petition_id' => $petition->id,
            'actor_id' => $actorId,
            'action' => $action,
            'note' => $note !== null ? mb_substr($note, 0, 500) : null,
            'created_at' => now(),
        ]);

        $this->outbox->record(...$events);
    }

    /** Loads and row-locks a petition for a state transition, or fails with a 404 rule violation. */
    public static function lock(int $petitionId): PetitionModel
    {
        return PetitionModel::query()->whereKey($petitionId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Petition not found.');
    }
}
