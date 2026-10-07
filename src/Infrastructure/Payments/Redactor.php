<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

/**
 * Masks secrets before provider payloads are logged or kept in the attempts log.
 * Used by the MTN MoMo and Orange Money adapters.
 */
final class Redactor
{
    /** Keys whose values are never kept (compared case-insensitively). */
    private const SECRET_KEYS = [
        'access_token', 'refresh_token', 'notif_token', 'api_key', 'apikey', 'merchant_key',
        'client_secret', 'pin', 'password', 'authorization', 'ocp-apim-subscription-key',
        'x-auth-token', 'subscription_key',
    ];

    /** Keys holding a phone number: keep only the last 3 digits. */
    private const MSISDN_KEYS = ['partyid', 'msisdn', 'subscriber_msisdn', 'customer_msisdn'];

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $k = is_string($key) ? strtolower($key) : $key;
            if (is_string($k) && in_array($k, self::SECRET_KEYS, true)) {
                $out[$key] = '[redacted]';
            } elseif (is_string($k) && in_array($k, self::MSISDN_KEYS, true) && is_scalar($value)) {
                $out[$key] = self::maskMsisdn((string) $value);
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    public static function maskMsisdn(string $msisdn): string
    {
        return strlen($msisdn) <= 3 ? '***' : str_repeat('*', strlen($msisdn) - 3).substr($msisdn, -3);
    }
}
