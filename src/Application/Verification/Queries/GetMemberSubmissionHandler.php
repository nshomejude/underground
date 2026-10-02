<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionInspector;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationRules;

final class GetMemberSubmissionHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionFiles $files,
        private readonly SubmissionInspector $inspector,
    ) {}

    public function __invoke(GetMemberSubmission $query): MemberSubmissionView
    {
        if (! $this->repository->emailVerified($query->userId)) {
            return new MemberSubmissionView(MemberSubmissionView::HUB);
        }

        $row = $this->repository->active($query->userId, $query->kind);
        if ($row === null) {
            $latest = $this->repository->latest($query->userId, $query->kind);

            return $latest === null || $latest->status === 'withdrawn'
                ? new MemberSubmissionView(MemberSubmissionView::HUB)
                : new MemberSubmissionView(MemberSubmissionView::STATUS, $this->statusData($latest));
        }
        if (! $row->isEditable()) {
            return new MemberSubmissionView(MemberSubmissionView::STATUS, $this->statusData($row));
        }

        $reached = $this->reachedStep($row);
        $step = max(1, min($query->step ?? $reached, $reached));
        $files = $this->files->of($row);
        $data = ['row' => $row, 'step' => $step, 'service' => $this->inspector, 'files' => $files];

        if ($row instanceof IdentityVerification) {
            $data['slots'] = VerificationRules::identitySlots($row->document_type);
            if ($step === 4) {
                $data['checks'] = $this->inspector->preChecks($row);
            }
            if ($step === 2 || $step === 4) {
                $data['dob'] = $row->dateOfBirth();
            }
        } elseif ($step === 4) {
            $data['checks'] = $this->inspector->preChecks($row);
            $data['missing'] = VerificationRules::missingCompanyDocuments($files);
        }

        return new MemberSubmissionView(MemberSubmissionView::FLOW, $data);
    }

    /** @return array<string, mixed> */
    private function statusData(IdentityVerification|CompanyVerification $row): array
    {
        return ['row' => $row, 'files' => $this->files->of($row), 'service' => $this->inspector];
    }

    private function reachedStep(IdentityVerification|CompanyVerification $row): int
    {
        if ($row->consent_at === null) {
            return 1;
        }
        $files = $this->files->of($row);

        if ($row instanceof CompanyVerification) {
            if ($row->registration_number === null || $row->last_step < 3) {
                return 2;
            }

            return VerificationRules::missingCompanyDocuments($files) === [] && $row->last_step >= 4 ? 4 : 3;
        }

        if ($row->document_type === null || $row->last_step < 3) {
            return 2;
        }

        return VerificationRules::missingIdentityFiles($row->document_type, $files) === [] && $row->last_step >= 4 ? 4 : 3;
    }
}
