<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/**
 * Admin: set the programme detail content (tagline, objectives, activities, partners,
 * video, brochure, key facts, FAQ and documents) shown on the public programme page.
 *
 * @param  array<string, mixed>  $content  keys of UpdateProgrammeContentHandler::FIELDS
 */
final readonly class UpdateProgrammeContent
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public array $content,
    ) {}
}
