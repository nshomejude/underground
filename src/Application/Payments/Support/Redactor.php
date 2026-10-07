<?php

declare(strict_types=1);

namespace Application\Payments\Support;

/** Strips secrets and phone numbers from provider payloads before they are stored. */
final class Redactor
{
    private const SENSITIVE = '/(msisdn|phone|partyid|payer|subscriber|token|secret|pin|password|authorization|signature|key)/i';

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key) === 1) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
