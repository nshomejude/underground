<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

/** One payment, visible to its payer and to finance staff; anyone else gets a 404. */
final readonly class GetPaymentIntent
{
    public function __construct(
        public string $intentId,
        public ?int $viewerId,
    ) {}
}
