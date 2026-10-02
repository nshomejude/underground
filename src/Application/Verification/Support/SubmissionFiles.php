<?php

declare(strict_types=1);

namespace Application\Verification\Support;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use Domain\Verification\Repositories\DocumentVault;
use Domain\Verification\Repositories\SubmissionRepository;
use Illuminate\Http\UploadedFile;

/** The files attached to a submission: who they belong to, where they live, how they change. */
final class SubmissionFiles
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly DocumentVault $vault) {}

    /** @return array<string, array{path: string, name: string, mime: string, size: int, width: ?int, height: ?int}> */
    public function of(IdentityVerification|CompanyVerification $row): array
    {
        return (array) ($row instanceof CompanyVerification ? $row->documents : $row->files);
    }

    /** @param  array<string, mixed>  $files */
    private function set(IdentityVerification|CompanyVerification $row, array $files): void
    {
        $this->repository->update($row, [$row instanceof CompanyVerification ? 'documents' : 'files' => $files ?: null]);
    }

    public function store(IdentityVerification|CompanyVerification $row, string $slot, UploadedFile $file): void
    {
        $meta = $this->vault->store((int) $row->user_id, $file, $slot);

        $files = $this->of($row);
        if (isset($files[$slot]['path'])) {
            $this->vault->delete($files[$slot]['path']);
        }
        $files[$slot] = $meta;
        $this->set($row, $files);
    }

    public function remove(IdentityVerification|CompanyVerification $row, string $slot): void
    {
        $files = $this->of($row);
        if (isset($files[$slot]['path'])) {
            $this->vault->delete($files[$slot]['path']);
        }
        unset($files[$slot]);
        $this->set($row, $files);
    }

    /** Delete every stored file of a submission. */
    public function deleteAll(IdentityVerification|CompanyVerification $row): int
    {
        $count = 0;
        foreach ($this->of($row) as $file) {
            if (isset($file['path']) && $this->vault->delete($file['path'])) {
                $count++;
            }
        }
        $this->set($row, []);
        $this->repository->update($row, ['files_purged_at' => now()]);

        return $count;
    }
}
