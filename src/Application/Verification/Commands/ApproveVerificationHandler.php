<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Events\CompanyVerified;
use Domain\Verification\Events\IdentityVerified;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;
use Shared\Outbox\Outbox;

final class ApproveVerificationHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly MemberNotifier $notifier,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ApproveVerification $command): void
    {
        $row = $this->repository->find($command->kind, $command->verificationId, excludeDrafts: true, forUpdate: true)
            ?? throw SubmissionNotFound::forId($command->kind->value, $command->verificationId);
        VerificationRules::assertReviewable((int) $row->user_id, $command->reviewerId, $this->repository->isAdmin($command->reviewerId), (string) $row->status);

        $expires = now()->addMonths((int) config('network.verification_valid_months', 24));
        $this->repository->update($row, [
            'status' => 'approved',
            'reviewed_by' => $command->reviewerId,
            'reviewed_at' => now(),
            'expires_at' => $expires,
            'rejection_reason' => null,
            'info_request' => null,
            'reviewer_notes' => $command->notes ?? $row->reviewer_notes,
        ]);
        $this->repository->recordEvent($row, 'approved', $command->reviewerId, $command->notes);
        $this->notifier->decision((int) $row->user_id, $command->kind->value, 'approved', ['expires' => $expires->format('j F Y')]);

        $this->outbox->record($command->kind === VerificationKind::Company
            ? new CompanyVerified((int) $row->id, (int) $row->user_id, $command->reviewerId, $expires->toIso8601String())
            : new IdentityVerified((int) $row->id, (int) $row->user_id, $command->reviewerId, $expires->toIso8601String()));
    }
}
