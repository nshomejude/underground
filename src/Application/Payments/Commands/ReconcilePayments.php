<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/**
 * Scheduled: re-query every open intent untouched for `payments.reconcile_after_minutes`
 * (lost or never-sent callbacks). Returns how many intents were examined.
 */
final readonly class ReconcilePayments
{
    public function __construct(public int $limit = 500) {}
}
