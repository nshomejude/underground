<?php

declare(strict_types=1);

namespace Tests\Unit\ApiProduct;

use Domain\ApiProduct\Exceptions\UnsafeWebhookUrl;
use Domain\ApiProduct\Webhooks\HostResolver;
use Domain\ApiProduct\Webhooks\RetryBackoff;
use Domain\ApiProduct\Webhooks\WebhookSignature;
use Domain\ApiProduct\Webhooks\WebhookUrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookDomainTest extends TestCase
{
    public function test_signature_round_trip_and_tamper_detection(): void
    {
        $body = '{"id":"e1"}';
        $header = WebhookSignature::header('whsec_secret', 1_760_000_000, $body);

        $this->assertMatchesRegularExpression('/^t=1760000000,v1=[a-f0-9]{64}$/', $header);
        $this->assertSame(hash_hmac('sha256', '1760000000.'.$body, 'whsec_secret'), WebhookSignature::sign('whsec_secret', 1_760_000_000, $body));
        $this->assertTrue(WebhookSignature::verify('whsec_secret', $header, $body, 300, 1_760_000_100));
        $this->assertFalse(WebhookSignature::verify('whsec_secret', $header, $body.' ', 300, 1_760_000_100), 'body tampering');
        $this->assertFalse(WebhookSignature::verify('other_secret', $header, $body, 300, 1_760_000_100), 'wrong secret');
        $this->assertFalse(WebhookSignature::verify('whsec_secret', $header, $body, 300, 1_760_001_000), 'stale timestamp');
        $this->assertFalse(WebhookSignature::verify('whsec_secret', 'garbage', $body));
    }

    public function test_backoff_is_exponential_and_finite(): void
    {
        $schedule = [60, 300, 1800, 7200, 21600];

        $this->assertSame(60, RetryBackoff::delayAfter(1, 6, $schedule));
        $this->assertSame(300, RetryBackoff::delayAfter(2, 6, $schedule));
        $this->assertSame(21600, RetryBackoff::delayAfter(5, 6, $schedule));
        $this->assertNull(RetryBackoff::delayAfter(6, 6, $schedule), 'attempts exhausted');
        $this->assertSame(21600, RetryBackoff::delayAfter(7, 9, $schedule), 'schedule is capped at its last step');
    }

    /** @return array<string, array{0: string}> */
    public static function blockedUrls(): array
    {
        return [
            'loopback ip' => ['https://127.0.0.1/hook'],
            'loopback name' => ['https://localhost/hook'],
            'private 10/8' => ['https://10.1.2.3/hook'],
            'private 172.16/12' => ['https://172.20.0.1/hook'],
            'private 192.168/16' => ['https://192.168.1.10/hook'],
            'cloud metadata' => ['https://169.254.169.254/latest/meta-data'],
            'cgnat' => ['https://100.64.0.1/hook'],
            'ipv6 loopback' => ['https://[::1]/hook'],
            'ipv6 unique local' => ['https://[fc00::1]/hook'],
            'ipv6 link local' => ['https://[fe80::1]/hook'],
            'ipv4-mapped loopback' => ['https://[::ffff:127.0.0.1]/hook'],
            'host resolving to private' => ['https://sneaky.example.com/hook'],
            'embedded credentials' => ['https://user:pass@93.184.216.34/hook'],
            'non-http scheme' => ['ftp://93.184.216.34/hook'],
            'not a url' => ['example'],
        ];
    }

    #[DataProvider('blockedUrls')]
    public function test_private_and_unsafe_targets_are_blocked(string $url): void
    {
        $this->expectException(UnsafeWebhookUrl::class);
        $this->guard(false)->assertSafe($url);
    }

    public function test_public_targets_pass_and_report_pinned_addresses(): void
    {
        $target = $this->guard(true)->assertSafe('https://hooks.example.com:8443/in');

        $this->assertSame('hooks.example.com', $target['host']);
        $this->assertSame(8443, $target['port']);
        $this->assertSame(['93.184.216.34'], $target['ips']);
        $this->assertSame(['2606:2800:220:1::1'], $this->guard(true)->assertSafe('https://[2606:2800:220:1::1]/x')['ips']);
    }

    public function test_plain_http_is_refused_when_https_is_required(): void
    {
        $this->guard(false)->assertSafe('http://hooks.example.com/in');
        $this->expectException(UnsafeWebhookUrl::class);
        $this->guard(true)->assertSafe('http://hooks.example.com/in');
    }

    private function guard(bool $requireHttps): WebhookUrlGuard
    {
        $resolver = new class implements HostResolver
        {
            public function resolve(string $host): array
            {
                return $host === 'sneaky.example.com' ? ['93.184.216.34', '10.0.0.7'] : ['93.184.216.34'];
            }
        };

        return new WebhookUrlGuard($resolver, $requireHttps);
    }
}
