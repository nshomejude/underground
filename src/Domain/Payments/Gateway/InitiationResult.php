<?php

declare(strict_types=1);

namespace Domain\Payments\Gateway;

final readonly class InitiationResult
{
    /**
     * @param  array<string, mixed>  $raw  redacted provider response for the attempts log
     */
    public function __construct(
        /** Provider-side id used for status queries (MTN X-Reference-Id; Orange pay_token or txnid). */
        public string $providerReference,
        /** Set when the payer must be redirected (Orange web payment); null when approval is on the phone. */
        public ?string $redirectUrl = null,
        /** Secret the provider echoes back in its notification (Orange notif_token); stored on the intent. */
        public ?string $notificationSecret = null,
        public array $raw = [],
    ) {}
}
