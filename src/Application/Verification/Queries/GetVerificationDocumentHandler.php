<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Application\Verification\Support\SubmissionFiles;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\DocumentVault;
use Domain\Verification\Repositories\SubmissionRepository;
use Infrastructure\Verification\DiskDocumentVault;

final class GetVerificationDocumentHandler
{
    public function __construct(
        private readonly SubmissionRepository $repository,
        private readonly SubmissionFiles $files,
        private readonly DocumentVault $vault,
    ) {}

    public function __invoke(GetVerificationDocument $query): VerificationDocument
    {
        $row = $this->repository->find($query->kind, $query->verificationId)
            ?? throw SubmissionNotFound::forId($query->kind->value, $query->verificationId);

        if ($row->user_id !== $query->requesterId && ! $this->repository->isAdmin($query->requesterId)) {
            // 404, not 403: a non-owner must not learn the submission exists.
            throw SubmissionNotFound::forId($query->kind->value, $query->verificationId);
        }

        $file = $this->files->of($row)[$query->slot] ?? null;
        if ($file === null || ! $this->vault->exists($file['path'])) {
            throw SubmissionNotFound::noFile($query->slot);
        }

        return new VerificationDocument(
            $this->vault->get($file['path']),
            $file['mime'],
            preg_replace('/[^\w.-]+/', '_', $file['name']) ?: 'document',
            array_key_exists($file['mime'], DiskDocumentVault::MIME_EXTENSIONS),
        );
    }
}
