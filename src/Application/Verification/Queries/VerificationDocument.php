<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

final readonly class VerificationDocument
{
    public function __construct(public string $contents, public string $mime, public string $downloadName, public bool $inline) {}
}
