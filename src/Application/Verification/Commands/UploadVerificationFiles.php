<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;
use Illuminate\Http\UploadedFile;

/** Attach uploaded documents to the draft. Handler returns the list of still-missing required slots. */
final readonly class UploadVerificationFiles
{
    /** @param  array<string, UploadedFile>  $files  slot => file */
    public function __construct(public int $userId, public VerificationKind $kind, public array $files) {}
}
