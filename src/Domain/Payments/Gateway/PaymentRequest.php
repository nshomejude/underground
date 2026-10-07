<?php

declare(strict_types=1);

namespace Domain\Payments\Gateway;

final readonly class PaymentRequest
{
    public function __construct(
        /** Our intent id (ULID); sent to the provider as the external/idempotency reference. */
        public string $reference,
        public int $amountMinor,
        public string $currency,
        /** E.164 digits without "+", e.g. 2376XXXXXXXX. */
        public string $msisdn,
        public string $description,
        /** Absolute URL the provider calls back; unique and signed per intent. */
        public string $callbackUrl,
        /** Where to send the payer after a redirect flow (Orange web payment). */
        public ?string $returnUrl = null,
    ) {}
}
