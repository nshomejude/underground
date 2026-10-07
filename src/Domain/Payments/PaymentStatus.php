<?php

declare(strict_types=1);

namespace Domain\Payments;

/** Lifecycle of a payment intent: pending -> processing -> succeeded|failed|expired; succeeded -> refunded. */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, match ($this) {
            self::Pending => [self::Processing, self::Succeeded, self::Failed, self::Expired],
            self::Processing => [self::Succeeded, self::Failed, self::Expired],
            self::Succeeded => [self::Refunded],
            self::Failed, self::Expired, self::Refunded => [],
        }, true);
    }

    /** No further provider outcome can change it (refund is an admin act, not a provider outcome). */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Expired, self::Refunded], true);
    }

    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
