<?php

declare(strict_types=1);

namespace Domain\Payments;

use Domain\Payments\Gateway\PaymentGateway;
use Domain\Shared\Exceptions\RuleViolation;

/** Resolves the configured gateway adapter for a channel, or by provider key. */
interface GatewaySelector
{
    /** Provider key that serves the channel (config payments.channels, else payments.default). */
    public function providerFor(string $channel): string;

    /** @throws RuleViolation (404) for an unknown provider */
    public function gateway(string $provider): PaymentGateway;
}
