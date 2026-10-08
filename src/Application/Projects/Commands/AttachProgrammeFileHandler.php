<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\ProgrammeFileRules;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class AttachProgrammeFileHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(AttachProgrammeFile $c): int
    {
        try {
            $this->access->assertAdmin($c->actorId);

            return DB::transaction(function () use ($c): int {
                $project = $this->access->managed($c->projectId, lock: true);
                $existing = ProgrammeFile::query()->where('project_id', $project->id)->where('kind', $c->kind);

                ProgrammeFileRules::assertAcceptable($c->kind, $c->mime, (int) $c->size, $existing->count());
                if ($c->kind !== ProgrammeFileRules::PARTNER && $c->path === null) {
                    throw RuleViolation::invalid('A file is required.', 'file');
                }
                if ($c->kind === ProgrammeFileRules::PARTNER && trim((string) $c->title) === '') {
                    throw RuleViolation::invalid('A partner needs a name.', 'partner_name');
                }

                $replaced = in_array($c->kind, ProgrammeFileRules::SINGLE, true) ? (clone $existing)->get() : collect();

                $file = ProgrammeFile::query()->create([
                    'project_id' => $project->id,
                    'kind' => $c->kind,
                    'title' => $c->title !== null ? mb_substr(trim($c->title), 0, 200) : null,
                    'disk' => $c->disk,
                    'path' => $c->path,
                    'original_name' => $c->originalName !== null ? mb_substr($c->originalName, 0, 255) : null,
                    'mime' => $c->mime,
                    'size' => $c->size,
                    'partner_url' => $c->partnerUrl,
                    'position' => (int) (clone $existing)->max('position') + 1,
                ]);

                foreach ($replaced as $old) {
                    $old->deleteStoredFile();
                    $old->delete();
                }

                $this->audit->record($project->id, $c->actorId, 'programme.file_attached', [
                    'project_id' => $project->id, 'file_id' => $file->id, 'kind' => $c->kind,
                ]);

                return (int) $file->id;
            });
        } catch (RuleViolation $violation) {
            if ($c->disk !== null && $c->path !== null) {
                Storage::disk($c->disk)->delete($c->path);
            }
            throw $violation;
        }
    }
}
