<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;

final class GetVerificationStatusHandler
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    public function __invoke(GetVerificationStatus $query): VerificationStatusView
    {
        $identity = VerificationRules::summarise($this->repository->history($query->userId, VerificationKind::Identity));
        $company = VerificationRules::summarise($this->repository->history($query->userId, VerificationKind::Company));

        return new VerificationStatusView(
            $identity,
            $company,
            $identity === 'approved' ? $this->repository->currentApprovalExpiry($query->userId, VerificationKind::Identity)?->format(DATE_ATOM) : null,
            $company === 'approved' ? $this->repository->currentApprovalExpiry($query->userId, VerificationKind::Company)?->format(DATE_ATOM) : null,
        );
    }
}
