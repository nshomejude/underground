<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** A member orders a printed document and starts paying for it. Returns [request_id, intent_id]. */
final readonly class CreatePrintRequest
{
    public function __construct(
        public int $userId,
        public string $document,
        public ?string $documentRef,
        public string $feeCode,
        public string $deliveryMethod,
        public ?string $deliveryAddress,
        public ?string $deliveryPhone,
        public string $msisdn,
        public ?string $channel,
        public string $idempotencyKey,
    ) {}
}
