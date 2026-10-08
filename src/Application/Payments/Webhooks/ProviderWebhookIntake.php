<?php

declare(strict_types=1);

namespace Application\Payments\Webhooks;

use Application\Payments\Commands\ConfirmPayment;
use Application\Payments\Support\PaymentSecrets;
use Application\Payments\Support\Redactor;
use Domain\Payments\Gateway\InvalidNotification;
use Domain\Payments\GatewaySelector;
use Domain\Payments\PaymentIntentRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;

/**
 * Inbound provider callback for one intent. The URL signature, then the adapter's own check,
 * authenticate it; every authenticated delivery is stored once per event id (repeats are no-ops).
 * The body is only a hint: crediting happens in ConfirmPayment after re-querying the provider.
 */
final readonly class ProviderWebhookIntake
{
    public function __construct(
        private PaymentSecrets $secrets,
        private PaymentIntentRepository $intents,
        private GatewaySelector $gateways,
        private CommandBus $commands,
    ) {}

    /** @return int HTTP status to answer the provider with */
    public function handle(string $provider, string $intentId, string $signature, Request $request): int
    {
        if (! $this->secrets->validSignature($provider, $intentId, $signature)) {
            return 404;
        }

        $intent = $this->intents->get($intentId);
        if ($intent === null || $intent->provider !== $provider) {
            return 404;
        }

        try {
            $gateway = $this->gateways->gateway($provider);
        } catch (RuleViolation) {
            return 404;
        }

        try {
            $notification = $gateway->verifyNotification($request, $intent->notificationSecret);
        } catch (InvalidNotification) {
            // At most one invalid receipt per intent and hour: a holder of the signed URL cannot grow
            // the table without bound. Older invalid receipts are pruned by payments:expire.
            $this->store($provider, 'invalid:'.$intent->id.':'.now()->format('YmdH'), $intent->id, false, [], $request);

            return 401;
        }

        // The intent comes from the signed URL only; bodies may carry other ids (Orange sends txnid).
        $eventId = mb_substr($notification->eventId, 0, 191);

        // Receipt and confirmation commit together: if confirming fails, the provider's retry is not deduped away.
        return DB::transaction(function () use ($provider, $eventId, $intent, $notification, $request): int {
            if (! $this->store($provider, $eventId, $intent->id, true, $notification->payload, $request)) {
                return 200; // duplicate delivery
            }

            $this->commands->dispatch(new ConfirmPayment($intent->id));

            DB::table('payment_webhook_receipts')->where('provider', $provider)->where('event_id', $eventId)
                ->update(['processed_at' => now()]);

            return 200;
        });
    }

    /** @param array<string, mixed> $payload */
    private function store(string $provider, string $eventId, string $intentId, bool $valid, array $payload, Request $request): bool
    {
        return DB::table('payment_webhook_receipts')->insertOrIgnore([
            'provider' => $provider,
            'event_id' => $eventId,
            'intent_id' => $intentId,
            'signature_valid' => $valid,
            'payload' => mb_substr((string) json_encode(Redactor::redact($payload)), 0, 65000),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]) === 1;
    }
}
