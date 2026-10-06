<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\SubmissionRepository;

final class MarkVerificationInReviewHandler
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    public function __invoke(MarkVerificationInReview $command): void
    {
        $row = $this->repository->find($command->kind, $command->verificationId, excludeDrafts: true, forUpdate: true)
            ?? throw SubmissionNotFound::forId($command->kind->value, $command->verificationId);

        if ($row->user_id === $command->reviewerId || $row->status !== 'submitted') {
            return;
        }

        $this->repository->update($row, ['status' => 'in_review', 'in_review_at' => now()]);
        $this->repository->recordEvent($row, 'in_review', $command->reviewerId);
    }
}
