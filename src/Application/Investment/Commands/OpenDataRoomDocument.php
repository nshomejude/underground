<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/**
 * Authorizes and logs one data-room download. A command (not a query) because every access is
 * written to the audit log. Returns ['path', 'name', 'mime'].
 */
final readonly class OpenDataRoomDocument
{
    public function __construct(
        public int $documentId,
        public int $viewerId,
    ) {}
}
