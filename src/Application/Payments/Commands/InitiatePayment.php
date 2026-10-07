<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/**
 * Start a mobile-money collection. Other contexts (dues, plans, projects) dispatch this and listen for
 * payments.payment.succeeded.v1 / payments.payment.failed.v1 carrying their purpose + payable.
 * The handler returns the intent id (ULID); the same idempotencyKey always returns the same intent.
 */
final readonly class InitiatePayment
{
    public const PURPOSES = ['dues', 'plan_subscription', 'project_contribution', 'donation', 'registration', 'certificate_printing', 'card_printing'];

    public const CHANNELS = ['mtn_momo', 'orange_money'];

    public function __construct(
        public string $purpose,
        /** Owning record type, e.g. "dues_invoice", "plan_change_request", "project". */
        public string $payableType,
        public string $payableId,
        public ?int $payerUserId,
        public int $amountMinor,
        public string $currency,
        /** null = resolve from the MSISDN prefix. */
        public ?string $channel,
        public string $msisdn,
        public string $idempotencyKey,
        public string $description = '',
    ) {}
}
