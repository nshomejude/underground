<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/**
 * Scheduled: open intents past their expiry are re-queried once more, then expired if the provider
 * still has no outcome. Returns how many intents were examined.
 */
final readonly class ExpireStalePayments
{
    public function __construct(public int $limit = 500) {}
}
