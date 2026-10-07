<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/** Finance staff record money received in cash or by bank transfer. Returns the new intent id. */
final readonly class RecordManualPayment
{
    public const METHODS = ['cash', 'bank_transfer'];

    public function __construct(
        public int $recordedBy,
        public string $purpose,
        public string $payableType,
        public string $payableId,
        public ?int $payerUserId,
        public int $amountMinor,
        public string $currency,
        public string $method,
        public string $reason,
        /** Private-disk path of the stored evidence (receipt, bank statement). */
        public string $attachmentPath,
        /** Bank or receipt reference, if any. */
        public ?string $externalReference = null,
        public string $description = '',
    ) {}
}
