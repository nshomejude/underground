<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/** Invariants of a posted opportunity and of who may see or answer it. */
final class OpportunityRules
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const VISIBILITY_MEMBERS = 'members';

    public const VISIBILITY_CONNECTIONS = 'connections';

    public const MAX_OPEN_PER_MEMBER = 25;

    /** Value range in integer minor units: both optional, non-negative, min <= max. */
    public function assertValueRange(?int $min, ?int $max): void
    {
        if (($min !== null && $min < 0) || ($max !== null && $max < 0)) {
            throw RuleViolation::invalid('Values cannot be negative.', 'value_min_minor');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw RuleViolation::invalid('The minimum value is above the maximum.', 'value_max_minor');
        }
    }

    public function assertDeadline(?DateTimeImmutable $deadline, DateTimeImmutable $now): void
    {
        if ($deadline !== null && $deadline->format('Y-m-d') < $now->format('Y-m-d')) {
            throw RuleViolation::invalid('The deadline is in the past.', 'deadline');
        }
    }

    public function assertCanPost(int $openCount): void
    {
        if ($openCount >= self::MAX_OPEN_PER_MEMBER) {
            throw RuleViolation::conflict(sprintf('You can have at most %d open opportunities. Close one first.', self::MAX_OPEN_PER_MEMBER));
        }
    }

    /**
     * May the viewer see this opportunity? The owner always can; others only when it is
     * open (or they already responded), never across a block, and for connections-only
     * postings only when connected.
     */
    public function canView(int $ownerId, int $viewerId, string $status, string $visibility, bool $blocked, bool $connected, bool $responded): bool
    {
        if ($ownerId === $viewerId) {
            return true;
        }
        if ($blocked) {
            return false;
        }
        if ($status !== self::STATUS_OPEN && ! $responded) {
            return false;
        }

        return $visibility === self::VISIBILITY_MEMBERS || $connected || $responded;
    }

    public function assertCanRespond(int $ownerId, int $viewerId, string $status, ?DateTimeImmutable $deadline, DateTimeImmutable $now, bool $alreadyResponded): void
    {
        if ($ownerId === $viewerId) {
            throw RuleViolation::invalid('You cannot respond to your own opportunity.');
        }
        if ($status !== self::STATUS_OPEN || ($deadline !== null && $deadline->format('Y-m-d') < $now->format('Y-m-d'))) {
            throw RuleViolation::conflict('This opportunity is no longer taking responses.');
        }
        if ($alreadyResponded) {
            throw RuleViolation::conflict('You have already responded to this opportunity.');
        }
    }
}
