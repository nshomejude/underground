<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use App\Models\IdentityVerification;
use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionInspector;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\SubmissionRepository;

final class GetVerificationForReviewHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionFiles $files,
        private readonly SubmissionInspector $inspector,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(GetVerificationForReview $query): array
    {
        $row = $this->repository->find($query->kind, $query->verificationId, true)
            ?? throw SubmissionNotFound::forId($query->kind->value, $query->verificationId);
        $row->load('user', 'reviewer');

        return [
            'kind' => $query->kind->value,
            'row' => $row,
            'files' => $this->files->of($row),
            'hints' => $this->inspector->hints($row),
            'events' => $row->events()->with('actor')->get(),
            'own' => $row->user_id === $query->viewerId,
            'reasons' => config('verification.rejection_reasons'),
            'dob' => $row instanceof IdentityVerification ? $row->dateOfBirth() : null,
            'service' => $this->inspector,
        ];
    }
}
