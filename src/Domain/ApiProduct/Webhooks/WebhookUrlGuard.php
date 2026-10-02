<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Webhooks;

use Domain\ApiProduct\Exceptions\UnsafeWebhookUrl;

/**
 * SSRF protection for webhook targets: https only when required (always in production), no embedded
 * credentials, and every resolved address must be public (no loopback, private, link-local, CGNAT,
 * documentation, multicast or reserved ranges, IPv4-mapped IPv6 included).
 */
final class WebhookUrlGuard
{
    /** @var list<string> */
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /** @var list<string> */
    private const BLOCKED_V6 = ['::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8'];

    public function __construct(private readonly HostResolver $resolver, private readonly bool $requireHttps) {}

    /**
     * @return array{host: string, port: int, ips: list<string>}
     *
     * @throws UnsafeWebhookUrl
     */
    public function assertSafe(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw UnsafeWebhookUrl::because('Enter a full URL such as https://example.com/hooks.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true) || ($this->requireHttps && $scheme !== 'https')) {
            throw UnsafeWebhookUrl::because('Webhook URLs must use https.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw UnsafeWebhookUrl::because('Webhook URLs must not contain credentials.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            throw UnsafeWebhookUrl::because('Webhook URLs must point to a public host.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw UnsafeWebhookUrl::because('That host could not be resolved.');
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw UnsafeWebhookUrl::because('Webhook URLs must point to a public host.');
            }
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), 'ips' => $ips];
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        // IPv4-mapped IPv6 (::ffff:a.b.c.d): judge the embedded IPv4 address.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $blocked = strlen($packed) === 4 ? self::BLOCKED_V4 : self::BLOCKED_V6;
        foreach ($blocked as $cidr) {
            if (self::inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $packedIp, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netPacked = (string) inet_pton($net);
        if (strlen($netPacked) !== strlen($packedIp)) {
            return false;
        }

        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        if ($fullBytes > 0 && substr($packedIp, 0, $fullBytes) !== substr($netPacked, 0, $fullBytes)) {
            return false;
        }
        $remainder = $bits % 8;
        if ($remainder === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($packedIp[$fullBytes]) & $mask) === (ord($netPacked[$fullBytes]) & $mask);
    }
}
