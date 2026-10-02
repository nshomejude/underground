<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionGuard;
use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;

final class UploadVerificationFilesHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionGuard $guard,
        private readonly SubmissionFiles $files,
    ) {}

    /** @return list<string> */
    public function __invoke(UploadVerificationFiles $command): array
    {
        $row = $this->guard->editable($command->userId, $command->kind);
        $company = $command->kind === VerificationKind::Company;

        if ($company ? ($row->registration_number === null || $row->company_name === '') : $row->document_type === null) {
            throw NotPermitted::because('Fill in the details first.');
        }

        foreach ($command->files as $slot => $file) {
            if (! $company && $slot === 'back' && ! in_array('back', VerificationRules::identitySlots($row->document_type), true)) {
                continue;
            }
            $this->files->store($row, $slot, $file);
        }

        $row->refresh();
        $files = $this->files->of($row);
        $missing = $company
            ? VerificationRules::missingCompanyDocuments($files)
            : VerificationRules::missingIdentityFiles($row->document_type, $files);

        if ($missing === []) {
            $this->repository->update($row, ['last_step' => max((int) $row->last_step, 4)]);
        }

        return $missing;
    }
}
