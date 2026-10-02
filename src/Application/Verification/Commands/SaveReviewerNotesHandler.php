<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\Repositories\SubmissionRepository;

final class SaveReviewerNotesHandler
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    public function __invoke(SaveReviewerNotes $command): void
    {
        $row = $this->repository->find($command->kind, $command->verificationId, true)
            ?? throw SubmissionNotFound::forId($command->kind->value, $command->verificationId);
        if ($row->user_id === $command->reviewerId || ! $this->repository->isAdmin($command->reviewerId)) {
            throw NotPermitted::because('Only another staff member may annotate this submission.');
        }

        $this->repository->update($row, ['reviewer_notes' => $command->notes]);
        $this->repository->recordEvent($row, 'note_saved', $command->reviewerId);
    }
}
