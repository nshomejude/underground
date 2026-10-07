<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * Where a deal sits in the pipeline. Open stages only move forward (skipping is
 * allowed); any open deal can be lost; won and lost are final. A deal is won
 * only with a positive value, so "value won" in analytics is always real money.
 */
enum DealStage: string
{
    case Lead = 'lead';
    case Contacted = 'contacted';
    case Negotiating = 'negotiating';
    case Won = 'won';
    case Lost = 'lost';

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }

    public function order(): int
    {
        return match ($this) {
            self::Lead => 0,
            self::Contacted => 1,
            self::Negotiating => 2,
            self::Won, self::Lost => 3,
        };
    }

    public function canMoveTo(self $to): bool
    {
        if ($this->isClosed() || $to === $this) {
            return false;
        }

        return $to === self::Lost || $to->order() > $this->order();
    }

    public function assertCanMoveTo(self $to, ?int $valueMinor, ?string $lostReason): void
    {
        if (! $this->canMoveTo($to)) {
            throw RuleViolation::conflict(sprintf('A deal cannot move from %s to %s.', $this->value, $to->value), 'stage');
        }
        if ($to === self::Won && ($valueMinor === null || $valueMinor <= 0)) {
            throw RuleViolation::invalid('Give the value of a won deal.', 'value_minor');
        }
        if ($to === self::Lost && ($lostReason === null || trim($lostReason) === '')) {
            throw RuleViolation::invalid('Say briefly why the deal was lost.', 'lost_reason');
        }
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
