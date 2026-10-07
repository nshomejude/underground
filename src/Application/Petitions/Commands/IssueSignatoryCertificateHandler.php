<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionCertificates;
use Application\Petitions\Support\PetitionJournal;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionSignatureModel;

final class IssueSignatoryCertificateHandler
{
    public function __construct(private readonly PetitionCertificates $certificates) {}

    public function __invoke(IssueSignatoryCertificate $command): int
    {
        $row = PetitionJournal::lock($command->petitionId);

        $signature = PetitionSignatureModel::query()->where('petition_id', $row->id)
            ->where('user_id', $command->userId)->whereNull('revoked_at')->first();

        if (! $row->isPublic() || $signature === null) {
            throw RuleViolation::notFound('You have not signed this petition.');
        }

        if (! $row->toDomain()->isCertifiable()) {
            throw RuleViolation::conflict('Participation certificates are issued once the petition has succeeded.');
        }

        return $this->certificates->issueSignatory($row, $signature, $command->userId)->id;
    }
}
