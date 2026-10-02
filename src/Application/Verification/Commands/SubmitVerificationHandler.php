<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionGuard;
use Application\Verification\Support\SubmissionInspector;
use Domain\Verification\Events\VerificationSubmitted;
use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;
use Shared\Outbox\Outbox;

final class SubmitVerificationHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionGuard $guard,
        private readonly SubmissionFiles $files,
        private readonly SubmissionInspector $inspector,
        private readonly MemberNotifier $notifier,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SubmitVerification $command): void
    {
        $row = $this->guard->editable($command->userId, $command->kind);
        $company = $command->kind === VerificationKind::Company;
        $files = $this->files->of($row);

        $missing = $company
            ? VerificationRules::missingCompanyDocuments($files)
            : VerificationRules::missingIdentityFiles($row->document_type, $files);
        $incomplete = $row->consent_at === null
            || ($company ? $row->company_name === '' || $row->registration_number === null : $row->full_name_on_document === null || $row->document_expiry === null);

        if ($missing !== [] || $incomplete) {
            throw RuleViolated::on('submission', 'Please finish every step and upload the required documents before submitting.');
        }
        if (! $company && $row->document_expiry->isPast()) {
            throw RuleViolated::on('submission', 'This document has expired. Please use a valid one.');
        }
        foreach ($this->inspector->preChecks($row) as $check) {
            if (! $check['ok']) {
                throw RuleViolated::on('submission', $check['label'].' did not pass. Please replace the file.');
            }
        }

        $this->repository->update($row, ['status' => 'submitted', 'submitted_at' => now(), 'last_step' => 5, 'info_request' => null]);
        $this->repository->recordEvent($row, 'submitted', $command->userId);
        $this->notifier->decision($command->userId, $command->kind->value, 'submitted');
        $this->outbox->record(new VerificationSubmitted($command->kind->value, (int) $row->id, $command->userId, $command->userId));
    }
}
