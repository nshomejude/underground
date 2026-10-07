<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

use Application\Petitions\Support\PetitionJournal;
use Domain\Petitions\Events\PetitionCertificateRevoked;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionCertificateModel;

final class RevokePetitionCertificateHandler
{
    public function __construct(private readonly PetitionJournal $journal) {}

    public function __invoke(RevokePetitionCertificate $command): void
    {
        $reason = trim($command->reason);

        if ($reason === '') {
            throw RuleViolation::invalid('Give a reason for the revocation.', 'reason');
        }

        $certificate = PetitionCertificateModel::query()->whereKey($command->certificateId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Certificate not found.');

        if ($certificate->revoked_at !== null) {
            throw RuleViolation::conflict('This certificate is already revoked.');
        }

        $certificate->forceFill(['revoked_at' => now(), 'revoked_reason' => mb_substr($reason, 0, 255)])->save();

        $this->journal->record($certificate->petition, $command->adminId, 'certificate_revoked', $certificate->serial.': '.$reason,
            new PetitionCertificateRevoked((string) $certificate->id, (string) $command->adminId, [
                'certificate_id' => (string) $certificate->id,
                'petition_id' => (string) $certificate->petition_id,
                'reason' => $reason,
            ]));
    }
}
