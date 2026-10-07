<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Reaction to payments.payment.failed.v1: the pending contribution is marked failed. */
final readonly class FailContribution
{
    public function __construct(
        public string $intentId,
    ) {}
}
