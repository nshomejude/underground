<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

final readonly class RemoveVerificationFile
{
    public function __construct(public int $userId, public VerificationKind $kind, public string $slot) {}
}
