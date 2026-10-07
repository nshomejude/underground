<?php

declare(strict_types=1);

namespace Application\Payments\Support;

use Domain\Payments\Msisdn;

/**
 * Keyed hashes for payments: the per-intent callback signature and the MSISDN lookup hash.
 * The key is PAYMENTS_CALLBACK_SECRET, or one derived from APP_KEY.
 */
final class PaymentSecrets
{
    public function callbackUrl(string $provider, string $intentId): string
    {
        return route('payments.webhook', [
            'provider' => $provider,
            'intent' => $intentId,
            'signature' => $this->signature($provider, $intentId),
        ]);
    }

    public function signature(string $provider, string $intentId): string
    {
        return hash_hmac('sha256', 'callback|'.$provider.'|'.$intentId, $this->key());
    }

    public function validSignature(string $provider, string $intentId, string $signature): bool
    {
        return hash_equals($this->signature($provider, $intentId), $signature);
    }

    public function msisdnHash(Msisdn $msisdn): string
    {
        return hash_hmac('sha256', 'msisdn|'.$msisdn->digits, $this->key());
    }

    private function key(): string
    {
        $secret = config('payments.callback_secret');

        if (is_string($secret) && $secret !== '') {
            return $secret;
        }

        return hash_hmac('sha256', 'fecapme-payments-callback', (string) config('app.key'));
    }
}
