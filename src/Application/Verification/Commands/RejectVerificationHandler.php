<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Events\VerificationRejected;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationRules;
use Shared\Outbox\Outbox;

final class RejectVerificationHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly MemberNotifier $notifier,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RejectVerification $command): void
    {
        $row = $this->repository->find($command->kind, $command->verificationId, excludeDrafts: true, forUpdate: true)
            ?? throw SubmissionNotFound::forId($command->kind->value, $command->verificationId);
        VerificationRules::assertReviewable((int) $row->user_id, $command->reviewerId, $this->repository->isAdmin($command->reviewerId), (string) $row->status);

        $reason = (string) config('verification.rejection_reasons.'.$command->reasonKey, $command->reasonKey);
        $full = trim($reason.($command->message ? ': '.$command->message : ''));

        $this->repository->update($row, [
            'status' => 'rejected',
            'reviewed_by' => $command->reviewerId,
            'reviewed_at' => now(),
            'rejection_reason' => $full,
            'info_request' => null,
            'reviewer_notes' => $command->notes ?? $row->reviewer_notes,
        ]);
        $this->repository->recordEvent($row, 'rejected', $command->reviewerId, $full, ['reason' => $command->reasonKey]);
        $this->notifier->decision((int) $row->user_id, $command->kind->value, 'rejected', ['reason' => $full]);

        $this->outbox->record(new VerificationRejected($command->kind->value, (int) $row->id, (int) $row->user_id, $command->reviewerId, $command->reasonKey));
    }
}
