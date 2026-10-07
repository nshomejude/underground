<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentPolicy;
use Application\Payments\Support\PaymentSecrets;
use Carbon\CarbonImmutable;
use Domain\Payments\ChannelResolver;
use Domain\Payments\Gateway\PaymentRequest;
use Domain\Payments\GatewaySelector;
use Domain\Payments\Msisdn;
use Domain\Payments\PaymentIntent;
use Domain\Payments\PaymentIntentRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\RateLimiter;
use Shared\Bus\Actor;
use Shared\Outbox\Outbox;
use Throwable;

/**
 * Opens a payment intent and asks the provider to collect. Idempotent on the command's key:
 * a repeat with the same terms returns the same intent id; different terms are a 409.
 * A provider error does not roll back the intent: it is marked failed with the attempt logged.
 */
final readonly class InitiatePaymentHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private GatewaySelector $gateways,
        private ChannelResolver $channels,
        private PaymentSecrets $secrets,
        private PaymentPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(InitiatePayment $command): string
    {
        $this->validate($command);
        $this->policy->authorizeInitiate(Actor::id(), $command->payerUserId);

        $existing = $this->intents->findByIdempotencyKey($command->idempotencyKey);
        if ($existing !== null) {
            return $this->replay($existing, $command);
        }

        // One active intent per invoice-like payable: hand back the pending one (M1).
        $singleSettlement = self::isSingleSettlement($command->payableType);
        if ($singleSettlement && ($open = $this->intents->findOpenForPayable($command->payableType, $command->payableId)) !== null) {
            return $open->id;
        }

        $msisdn = Msisdn::parse($command->msisdn);
        $this->throttleNumber($this->secrets->msisdnHash($msisdn));
        $channel = $command->channel ?? $this->channels->resolve($msisdn)
            ?? throw RuleViolation::invalid('We could not tell the operator of this number; choose MTN or Orange.', 'channel');

        $provider = $this->gateways->providerFor($channel);
        $gateway = $this->gateways->gateway($provider);

        $intent = PaymentIntent::open(
            id: $this->intents->nextId(),
            purpose: $command->purpose,
            payableType: $command->payableType,
            payableId: $command->payableId,
            payerUserId: $command->payerUserId,
            amountMinor: $command->amountMinor,
            currency: strtoupper($command->currency),
            channel: $channel,
            provider: $provider,
            msisdn: $msisdn,
            msisdnHash: $this->secrets->msisdnHash($msisdn),
            idempotencyKey: $command->idempotencyKey,
            description: mb_substr($command->description, 0, 255),
            expiresAt: CarbonImmutable::now()->modify('+'.max(1, (int) config('payments.intent_ttl_minutes', 30)).' minutes'),
            actorId: Actor::id(),
        );

        if (! $this->intents->add($intent)) {
            // Lost a race on the payable (another intent opened meanwhile): that one is the answer.
            if ($singleSettlement && ($open = $this->intents->findOpenForPayable($command->payableType, $command->payableId)) !== null
                && $open->idempotencyKey !== $command->idempotencyKey) {
                return $open->id;
            }

            // Lost a race on the idempotency key: the winner's intent is the answer.
            $winner = $this->intents->findByIdempotencyKey($command->idempotencyKey)
                ?? throw RuleViolation::conflict('This payment is already being processed.');

            return $this->replay($winner, $command);
        }
        $this->outbox->record(...$intent->releaseEvents());

        try {
            $result = $gateway->initiate(new PaymentRequest(
                reference: $intent->id,
                amountMinor: $intent->amountMinor,
                currency: $intent->currency,
                msisdn: $msisdn->digits,
                description: $intent->description !== '' ? $intent->description : 'FECAPME payment',
                callbackUrl: $this->secrets->callbackUrl($provider, $intent->id),
                returnUrl: route('payments.status', $intent->id),
            ));
            $intent->markProcessing($result->providerReference, $result->notificationSecret, $result->redirectUrl);
            $this->intents->recordAttempt($intent->id, 'initiate', true, $result->raw);
        } catch (Throwable $e) {
            report($e);
            $this->intents->recordAttempt($intent->id, 'initiate', false, [], $e::class.': '.$e->getMessage());
            $intent->actingAs(null)->fail('The provider could not start the payment.');
        }

        $this->intents->save($intent);
        $this->outbox->record(...$intent->releaseEvents());

        return $intent->id;
    }

    /**
     * Every new intent pushes a USSD prompt to the number: cap prompts per number across payers,
     * purposes and IPs so nobody can harass a phone (or burn provider calls). Replays are free.
     */
    private function throttleNumber(string $msisdnHash): void
    {
        $limits = (array) config('payments.msisdn_limits', []);
        $windows = [
            'm10' => [(int) ($limits['per_10_minutes'] ?? 3), 600],
            'day' => [(int) ($limits['per_day'] ?? 10), 86_400],
        ];

        foreach ($windows as $name => [$max, $decay]) {
            if ($max > 0 && RateLimiter::tooManyAttempts("payments:msisdn:{$name}:{$msisdnHash}", $max)) {
                throw RuleViolation::tooManyRequests('Too many payment requests were sent to this number. Please try again later.');
            }
        }
        foreach ($windows as $name => [$max, $decay]) {
            if ($max > 0) {
                RateLimiter::hit("payments:msisdn:{$name}:{$msisdnHash}", $decay);
            }
        }
    }

    /** Payables settled by exactly one payment (invoices, print requests, plan checkouts). */
    public static function isSingleSettlement(string $payableType): bool
    {
        return in_array($payableType, (array) config('payments.single_settlement_payables', []), true);
    }

    private function replay(PaymentIntent $existing, InitiatePayment $command): string
    {
        $same = $existing->amountMinor === $command->amountMinor
            && $existing->currency === strtoupper($command->currency)
            && $existing->purpose === $command->purpose
            && $existing->payableType === $command->payableType
            && $existing->payableId === $command->payableId
            && $existing->payerUserId === $command->payerUserId;

        if (! $same) {
            throw RuleViolation::conflict('This idempotency key was already used for a different payment.');
        }

        return $existing->id;
    }

    private function validate(InitiatePayment $command): void
    {
        if (! in_array($command->purpose, InitiatePayment::PURPOSES, true)) {
            throw RuleViolation::invalid('Unknown payment purpose.', 'purpose');
        }
        if ($command->channel !== null && ! in_array($command->channel, InitiatePayment::CHANNELS, true)) {
            throw RuleViolation::invalid('Choose MTN Mobile Money or Orange Money.', 'channel');
        }
        if (trim($command->payableType) === '' || trim($command->payableId) === '' || mb_strlen($command->payableType) > 60 || mb_strlen($command->payableId) > 64) {
            throw RuleViolation::invalid('The payable reference is invalid.', 'payable_id');
        }
        if ($command->idempotencyKey === '' || mb_strlen($command->idempotencyKey) > 255) {
            throw RuleViolation::invalid('An idempotency key of at most 255 characters is required.', 'idempotency_key');
        }
    }
}
