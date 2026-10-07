<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionJournal;
use DateTimeImmutable;
use Domain\Petitions\Events\PetitionSubmitted;
use Domain\Petitions\Petition;
use Domain\Petitions\PetitionStatus;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Contracts\CurrentCompany;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Str;
use Infrastructure\Petitions\Models\PetitionModel;
use Throwable;

final class CreatePetitionHandler
{
    /** Submissions a member may have awaiting moderation at once. */
    public const MAX_PENDING = 3;

    public function __construct(
        private readonly CompanyStanding $standing,
        private readonly CurrentCompany $company,
        private readonly PetitionJournal $journal,
    ) {}

    public function __invoke(CreatePetition $command): int
    {
        if (! $this->standing->isInGoodStanding($command->actorId)) {
            throw RuleViolation::forbidden('Only members in good standing can start a petition.');
        }

        try {
            $closesAt = new DateTimeImmutable($command->closesAt);
        } catch (Throwable) {
            throw RuleViolation::invalid('The deadline is not a valid date.', 'closes_at');
        }

        Petition::assertValidGoalAndDeadline($command->signatureGoal, $closesAt, now()->toDateTimeImmutable());

        $pending = PetitionModel::query()->where('created_by', $command->actorId)
            ->where('status', PetitionStatus::Draft->value)->count();

        if ($pending >= self::MAX_PENDING) {
            throw RuleViolation::tooManyRequests('You already have '.self::MAX_PENDING.' petitions awaiting moderation.');
        }

        $petition = PetitionModel::query()->create([
            'slug' => Str::limit(Str::slug($command->title), 100, '').'-'.Str::lower(Str::random(6)),
            'title' => trim($command->title),
            'summary' => trim($command->summary),
            'demands' => trim($command->demands),
            'target_authority' => trim($command->targetAuthority),
            'category' => $command->category,
            'created_by' => $command->actorId,
            'company_id' => $this->company->idFor($command->actorId),
            'status' => PetitionStatus::Draft->value,
            'signature_goal' => $command->signatureGoal,
            'closes_at' => $closesAt,
        ]);

        $this->journal->record($petition, $command->actorId, 'submitted', null, new PetitionSubmitted(
            (string) $petition->id, (string) $command->actorId,
            ['petition_id' => (string) $petition->id, 'member_id' => $command->actorId],
        ));

        return $petition->id;
    }
}
