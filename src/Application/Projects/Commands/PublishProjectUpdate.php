<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: publish a progress update/report with optional attachments. */
final readonly class PublishProjectUpdate
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $title,
        public string $body,
        /** @var list<array{path: string, original_name: string, mime: string, size: int}> */
        public array $attachments = [],
    ) {}
}
