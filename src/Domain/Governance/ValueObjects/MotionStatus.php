<?php

declare(strict_types=1);

namespace Domain\Governance\ValueObjects;

/** Stored status strings of a motion (mirrors the `motions.status` column). */
final class MotionStatus
{
    public const DRAFT = 'draft';

    public const OPEN = 'open';

    public const PASSED = 'passed';

    public const REJECTED = 'rejected';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    public const DECIDED = [self::PASSED, self::REJECTED, self::CLOSED];
}
