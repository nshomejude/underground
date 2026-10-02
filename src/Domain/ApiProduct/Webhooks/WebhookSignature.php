<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Webhooks;

/**
 * HMAC-SHA256 webhook signature. The signed string is "{timestamp}.{body}"; the header is
 * "t={timestamp},v1={hex}". Receivers recompute it with their endpoint secret and reject stale timestamps.
 */
final class WebhookSignature
{
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function header(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.self::sign($secret, $timestamp, $body);
    }

    public static function verify(string $secret, string $header, string $body, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if (! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m)) {
            return false;
        }
        $timestamp = (int) $m[1];
        if (abs(($now ?? time()) - $timestamp) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(self::sign($secret, $timestamp, $body), $m[2]);
    }
}
