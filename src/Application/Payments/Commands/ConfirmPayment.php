<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/**
 * Internal: ask the provider for the authoritative status of an intent and apply it.
 * Dispatched by the webhook intake and the reconcile/expiry sweeps. Returns the resulting status.
 */
final readonly class ConfirmPayment
{
    public function __construct(
        public string $intentId,
        /** Expire the intent if it is still pending at the provider and past its expiry. */
        public bool $expireIfStale = false,
    ) {}
}
