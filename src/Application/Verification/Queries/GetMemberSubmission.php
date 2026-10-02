<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\VerificationKind;

/** The member's own submission page: resolves whether to show the flow, the status or go back to the hub. */
final readonly class GetMemberSubmission
{
    public function __construct(public int $userId, public VerificationKind $kind, public ?int $step = null) {}
}
