<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Application\Verification\Support\SubmissionFiles;
use Application\Verification\Support\SubmissionGuard;
use Domain\Verification\Repositories\SubmissionRepository;

final class RemoveVerificationFileHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionGuard $guard,
        private readonly SubmissionFiles $files,
    ) {}

    public function __invoke(RemoveVerificationFile $command): void
    {
        $row = $this->guard->editable($command->userId, $command->kind);
        $this->files->remove($row, $command->slot);
        $this->repository->update($row, ['last_step' => min((int) $row->last_step, 3)]);
    }
}
