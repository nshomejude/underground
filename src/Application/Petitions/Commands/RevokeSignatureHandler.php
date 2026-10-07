<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\SignatureRevoked;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionSignatureModel;
use Shared\Outbox\Outbox;

final class RevokeSignatureHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(RevokeSignature $command): void
    {
        $row = PetitionJournal::lock($command->petitionId);

        $signature = PetitionSignatureModel::query()->where('petition_id', $row->id)
            ->where('user_id', $command->userId)->whereNull('revoked_at')->first();

        if (! $row->isPublic() || $signature === null) {
            throw RuleViolation::notFound('You have not signed this petition.');
        }

        $petition = $row->toDomain();
        $petition->removeSignature(now()->toDateTimeImmutable());

        $signature->forceFill(['revoked_at' => now()])->save();
        $row->absorb($petition)->save();

        $this->outbox->record(new SignatureRevoked((string) $row->id, (string) $command->userId, [
            'petition_id' => (string) $row->id,
            'member_id' => $command->userId,
        ]));
    }
}
