<?php

declare(strict_types=1);

namespace Domain\Payments\Gateway;

final readonly class ProviderStatus
{
    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        /** One of the constants above. */
        public string $status,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public ?string $failureReason = null,
        /** Provider financial transaction id, for reconciliation. */
        public ?string $providerTransactionId = null,
        public array $raw = [],
    ) {}
}
