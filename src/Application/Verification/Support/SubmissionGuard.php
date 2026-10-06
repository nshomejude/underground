<?php

declare(strict_types=1);

namespace Application\Verification\Support;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;

/** Preconditions shared by the member-side handlers. */
final class SubmissionGuard
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    /** The member's open draft, locked for the rest of the transaction; their email must be verified. */
    public function editable(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification
    {
        if (! $this->repository->emailVerified($userId)) {
            throw NotPermitted::because('Verify your email first.');
        }
        $row = $this->repository->active($userId, $kind, forUpdate: true);
        if ($row === null || ! $row->isEditable()) {
            throw NotPermitted::because('There is no draft to edit.');
        }

        return $row;
    }
}
