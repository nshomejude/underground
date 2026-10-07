<?php

declare(strict_types=1);

namespace Domain\Fees;

use Domain\Shared\Exceptions\RuleViolation;

/** Fulfilment lifecycle: pending_payment -> paid -> printing -> ready -> collected | delivered. */
enum PrintRequestStatus: string
{
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Printing = 'printing';
    case Ready = 'ready';
    case Collected = 'collected';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Paid, self::Cancelled],
            self::Paid => [self::Printing, self::Refunded],
            self::Printing => [self::Ready, self::Refunded],
            self::Ready => [self::Collected, self::Delivered, self::Refunded],
            default => [],
        };
    }

    public function canBecome(self $target): bool
    {
        return in_array($target, $this->next(), true);
    }

    public function assertCanBecome(self $target): void
    {
        if (! $this->canBecome($target)) {
            throw RuleViolation::conflict(sprintf('A %s request cannot become %s.', $this->label(), $target->label()), 'status');
        }
    }

    public function isPaid(): bool
    {
        return in_array($this, [self::Paid, self::Printing, self::Ready, self::Collected, self::Delivered], true);
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    public function label(): string
    {
        return str_replace('_', ' ', $this->value);
    }

    /** Statuses staff move a request to from the fulfilment queue (refund has its own action). */
    public const ADMIN_TARGETS = ['printing', 'ready', 'collected', 'delivered', 'cancelled'];
}
