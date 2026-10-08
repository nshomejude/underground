<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class RemoveProgrammeFileHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(RemoveProgrammeFile $c): void
    {
        $this->access->assertAdmin($c->actorId);
        $file = ProgrammeFile::query()->whereKey($c->fileId)->where('project_id', $c->projectId)->first()
            ?? throw RuleViolation::notFound('Programme file not found.');

        $file->deleteStoredFile();
        $file->delete();

        $this->audit->record($c->projectId, $c->actorId, 'programme.file_removed', [
            'project_id' => $c->projectId, 'file_id' => $c->fileId, 'kind' => $file->kind,
        ]);
    }
}
