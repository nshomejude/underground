<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationRules;

final class StartVerificationHandler
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    public function __invoke(StartVerification $command): int
    {
        if (! $this->repository->emailVerified($command->userId)) {
            throw NotPermitted::because('Verify your email first.');
        }

        $active = $this->repository->active($command->userId, $command->kind);
        if ($active !== null) {
            return (int) $active->id;
        }

        if (! VerificationRules::canStart(false, $this->repository->currentApprovalExpiry($command->userId, $command->kind), now())) {
            throw NotPermitted::because('You already hold a current verification.');
        }

        $row = $this->repository->createDraft($command->userId, $command->kind);
        $this->repository->recordEvent($row, 'draft_started', $command->userId);

        return (int) $row->id;
    }
}
