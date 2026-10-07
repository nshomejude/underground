<?php

declare(strict_types=1);

namespace Interfaces\Http\Payments;

use Application\Payments\Webhooks\ProviderWebhookIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/payments/{provider}/{intent}/{signature}: no session, no CSRF, throttled per IP. */
final class PaymentWebhookController
{
    public function __construct(private readonly ProviderWebhookIntake $intake) {}

    public function __invoke(Request $request, string $provider, string $intent, string $signature): JsonResponse
    {
        $status = $this->intake->handle($provider, $intent, $signature, $request);

        return response()->json(['received' => $status === 200], $status);
    }
}
