<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use App\Models\User;
use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\PetitionSigned;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Contracts\CurrentCompany;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionSignatureModel;
use Shared\Outbox\Outbox;

final class SignPetitionHandler
{
    public function __construct(
        private readonly CompanyStanding $standing,
        private readonly CurrentCompany $company,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SignPetition $command): int
    {
        // The petition row lock serialises concurrent signatures (and the counter);
        // the unique (petition_id, user_id) index is the last line of defence.
        $row = PetitionJournal::lock($command->petitionId);

        if (! $row->isPublic()) {
            throw RuleViolation::notFound('Petition not found.');
        }

        $petition = $row->toDomain();
        $petition->assertSignable(now()->toDateTimeImmutable());

        if (! $this->standing->isInGoodStanding($command->userId)) {
            throw RuleViolation::forbidden('Only members in good standing can sign petitions.');
        }

        $existing = PetitionSignatureModel::query()->where('petition_id', $row->id)->where('user_id', $command->userId)->first();

        if ($existing !== null && $existing->revoked_at === null) {
            throw RuleViolation::conflict('You have already signed this petition.');
        }

        $user = User::query()->findOrFail($command->userId);
        $attributes = [
            'company_id' => $this->company->idFor($command->userId),
            'signer_name' => $user->name,
            'signer_role' => self::clean($command->signerRole, 120),
            'comment' => self::clean($command->comment, 500),
            'ip_hash' => $command->ip !== null ? hash_hmac('sha256', $command->ip, (string) config('app.key')) : null,
            'signed_at' => now(),
            'revoked_at' => null,
        ];

        if ($existing !== null) {
            $existing->forceFill($attributes)->save();
            $signature = $existing;
        } else {
            $signature = PetitionSignatureModel::query()->create($attributes + ['petition_id' => $row->id, 'user_id' => $command->userId]);
        }

        $petition->recordSignature(now()->toDateTimeImmutable());
        $row->absorb($petition)->save();

        $this->outbox->record(new PetitionSigned((string) $row->id, (string) $command->userId, [
            'petition_id' => (string) $row->id,
            'member_id' => $command->userId,
        ]));

        return $signature->id;
    }

    private static function clean(?string $value, int $max): ?string
    {
        $value = $value !== null ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
