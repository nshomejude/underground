<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/**
 * Admin: attach an already-stored file (or a logo-less partner entry) to a programme.
 * The caller stores the bytes on the documents disk first; the handler applies the
 * ProgrammeFileRules and deletes the stored file if they refuse it.
 */
final readonly class AttachProgrammeFile
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $kind,
        public ?string $disk,
        public ?string $path,
        public ?string $mime,
        public ?int $size,
        public ?string $originalName,
        public ?string $title = null,
        public ?string $partnerUrl = null,
    ) {}
}
