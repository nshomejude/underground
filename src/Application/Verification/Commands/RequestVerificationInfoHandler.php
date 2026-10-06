<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationRules;

final class RequestVerificationInfoHandler
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly MemberNotifier $notifier) {}

    public function __invoke(RequestVerificationInfo $command): void
    {
        $row = $this->repository->find($command->kind, $command->verificationId, excludeDrafts: true, forUpdate: true)
            ?? throw SubmissionNotFound::forId($command->kind->value, $command->verificationId);
        VerificationRules::assertReviewable((int) $row->user_id, $command->reviewerId, $this->repository->isAdmin($command->reviewerId), (string) $row->status);

        $this->repository->update($row, ['status' => 'in_review', 'info_request' => $command->message, 'in_review_at' => $row->in_review_at ?? now()]);
        $this->repository->recordEvent($row, 'info_requested', $command->reviewerId, $command->message);
        $this->notifier->decision((int) $row->user_id, $command->kind->value, 'info_requested', ['message' => $command->message]);
    }
}
