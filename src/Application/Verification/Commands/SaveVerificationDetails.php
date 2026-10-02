<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Save the step-2 details of a draft (identity or company fields, validated by the caller). */
final readonly class SaveVerificationDetails
{
    /** @param  array<string, mixed>  $details */
    public function __construct(public int $userId, public VerificationKind $kind, public array $details) {}
}
