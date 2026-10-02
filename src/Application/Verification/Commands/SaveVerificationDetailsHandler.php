<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionGuard;
use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;

final class SaveVerificationDetailsHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionGuard $guard,
        private readonly SubmissionFiles $files,
    ) {}

    public function __invoke(SaveVerificationDetails $command): void
    {
        $row = $this->guard->editable($command->userId, $command->kind);
        if ($row->consent_at === null) {
            throw NotPermitted::because('Consent comes first.');
        }
        $data = $command->details;
        $step = max((int) $row->last_step, 3);

        if ($command->kind === VerificationKind::Company) {
            $this->repository->update($row, [
                'company_name' => $data['company_name'],
                'trading_name' => $data['trading_name'] ?? null,
                'registration_number' => $data['registration_number'],
                'country' => $data['country'],
                'incorporation_date' => $data['incorporation_date'],
                'website' => $data['website'] ?? null,
                'registered_address' => $data['registered_address'],
                'applicant_role' => $data['applicant_role'],
                'sectors' => array_values($data['sectors'] ?? []),
                'last_step' => $step,
            ]);

            return;
        }

        $this->repository->update($row, [
            'document_type' => $data['document_type'],
            'document_country' => $data['document_country'],
            'full_name_on_document' => $data['full_name_on_document'],
            'date_of_birth_encrypted' => encrypt($data['date_of_birth']),
            'document_expiry' => $data['document_expiry'],
            'document_number_last4' => strtoupper(substr((string) preg_replace('/\s+/', '', $data['document_number_last4']), -4)),
            'last_step' => $step,
        ]);

        // A passport has no back side; drop a stale one if the type changed.
        if (! in_array($row->document_type, VerificationRules::TWO_SIDED, true) && ($this->files->of($row)['back'] ?? null)) {
            $this->files->remove($row, 'back');
        }
    }
}
