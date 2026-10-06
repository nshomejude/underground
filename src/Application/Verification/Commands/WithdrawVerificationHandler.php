<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use App\Models\IdentityVerification;
use Application\Verification\Support\SubmissionFiles;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\SubmissionRepository;

final class WithdrawVerificationHandler
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly SubmissionFiles $files) {}

    public function __invoke(WithdrawVerification $command): void
    {
        $row = $this->repository->active($command->userId, $command->kind, forUpdate: true)
            ?? throw SubmissionNotFound::forKind($command->kind->value);

        $this->files->deleteAll($row);

        if ($row->status === 'draft') {
            $this->repository->deleteDraft($row);

            return;
        }

        $attributes = ['status' => 'withdrawn'];
        if ($row instanceof IdentityVerification) {
            $attributes['date_of_birth_encrypted'] = null;
        }
        $this->repository->update($row, $attributes);
        $this->repository->recordEvent($row, 'withdrawn', $command->userId);
    }
}
