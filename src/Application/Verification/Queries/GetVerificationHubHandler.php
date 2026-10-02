<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;

final class GetVerificationHubHandler
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly GetVerificationStatusHandler $status) {}

    /** @return array<string, mixed> */
    public function __invoke(GetVerificationHub $query): array
    {
        $canStart = fn (VerificationKind $kind): bool => VerificationRules::canStart(
            $this->repository->active($query->userId, $kind) !== null,
            $this->repository->currentApprovalExpiry($query->userId, $kind),
            now(),
        );

        return [
            'emailVerified' => $this->repository->emailVerified($query->userId),
            'identity' => $this->repository->latest($query->userId, VerificationKind::Identity),
            'company' => $this->repository->latest($query->userId, VerificationKind::Company),
            'status' => ($this->status)(new GetVerificationStatus($query->userId))->toArray(),
            'canStartIdentity' => $canStart(VerificationKind::Identity),
            'canStartCompany' => $canStart(VerificationKind::Company),
        ];
    }
}
