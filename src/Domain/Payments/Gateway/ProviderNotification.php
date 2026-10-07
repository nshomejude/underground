<?php

declare(strict_types=1);

namespace Domain\Payments\Gateway;

final readonly class ProviderNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        /** Provider-unique event id for de-duplication (fallback: hash of the body). */
        public string $eventId,
        public string $providerReference,
        /** What the notification claims; never trusted without fetchStatus(). */
        public string $claimedStatus,
        public array $payload = [],
    ) {}
}
