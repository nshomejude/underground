<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Domain\Payments\Gateway\PaymentGateway;
use Domain\Payments\GatewaySelector;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\Container\Container;

/** Reads config/payments.php: channels => provider key, drivers / <key>.gateway => adapter class. */
final class ConfigGatewaySelector implements GatewaySelector
{
    public function __construct(private readonly Container $container) {}

    public function providerFor(string $channel): string
    {
        $provider = config("payments.channels.{$channel}");

        return is_string($provider) && $provider !== '' ? $provider : (string) config('payments.default', 'fake');
    }

    public function gateway(string $provider): PaymentGateway
    {
        if (preg_match('/^[a-z0-9_]{1,30}$/', $provider) !== 1) {
            throw RuleViolation::notFound('Unknown payment provider.');
        }

        if ($provider === 'fake' && app()->isProduction()) {
            throw new \RuntimeException('The fake payment gateway is disabled in production; set PAYMENTS_GATEWAY.');
        }

        // Adapters register as `payments.gateway.<key>` (tag `payments.gateways`); config drivers are a fallback.
        if ($this->container->bound("payments.gateway.{$provider}")) {
            $gateway = $this->container->make("payments.gateway.{$provider}");
        } else {
            $class = config("payments.drivers.{$provider}");

            if (! is_string($class) || ! class_exists($class)) {
                throw RuleViolation::notFound('Unknown payment provider.');
            }

            $gateway = $this->container->make($class);
        }

        if (! $gateway instanceof PaymentGateway || $gateway->provider() !== $provider) {
            throw RuleViolation::notFound('Unknown payment provider.');
        }

        return $gateway;
    }
}
