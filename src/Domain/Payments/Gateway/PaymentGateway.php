<?php

declare(strict_types=1);

namespace Domain\Payments\Gateway;

use Illuminate\Http\Request;

/**
 * Port for a mobile-money provider (MTN MoMo, Orange Money, Fake). Adapters live in
 * Infrastructure\Payments. Amounts are integer minor units; XAF has no minor unit, so 5000 XAF = 5000.
 */
interface PaymentGateway
{
    /** Provider key used in routes and config: "mtn_momo", "orange_money" or "fake". */
    public function provider(): string;

    /** Start a collection. Must be idempotent on $request->reference. */
    public function initiate(PaymentRequest $request): InitiationResult;

    /** Authoritative status from the provider; callers must use this before crediting. */
    public function fetchStatus(string $providerReference): ProviderStatus;

    /**
     * Authenticate an inbound provider notification and extract what it claims.
     * Throws InvalidNotification when it cannot be authenticated. A valid notification is still
     * only a hint: the payment is confirmed via fetchStatus().
     *
     * @param  string|null  $expectedSecret  the notificationSecret stored on the intent, if any
     */
    public function verifyNotification(Request $request, ?string $expectedSecret): ProviderNotification;
}
