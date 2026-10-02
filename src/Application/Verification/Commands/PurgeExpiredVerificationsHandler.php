<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use App\Models\IdentityVerification;
use Application\Verification\Support\SubmissionFiles;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;

final class PurgeExpiredVerificationsHandler
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly SubmissionFiles $files) {}

    /** @return array{purged: int, expired: int, stripped: int} */
    public function __invoke(PurgeExpiredVerifications $command): array
    {
        $out = ['purged' => 0, 'expired' => 0, 'stripped' => 0];
        $cutoff = now()->subDays((int) config('verification.retention_days', 30));

        foreach (VerificationKind::cases() as $kind) {
            foreach ($this->repository->lapsedApprovals($kind) as $row) {
                $this->repository->update($row, ['status' => 'expired']);
                $this->repository->recordEvent($row, 'expired');
                $out['expired']++;
            }

            foreach ($this->repository->purgeable($kind, $cutoff) as $row) {
                $this->files->deleteAll($row);
                if ($row instanceof IdentityVerification) {
                    $this->repository->update($row, ['date_of_birth_encrypted' => null]);
                }
                $this->repository->recordEvent($row, 'files_purged');
                $out['purged']++;
            }

            if (config('verification.strip_approved_files')) {
                $before = now()->subDays((int) config('verification.strip_approved_after_days', 7));
                foreach ($this->repository->strippable($kind, $before) as $row) {
                    $this->files->deleteAll($row);
                    $this->repository->recordEvent($row, 'files_stripped');
                    $out['stripped']++;
                }
            }
        }

        return $out;
    }
}
