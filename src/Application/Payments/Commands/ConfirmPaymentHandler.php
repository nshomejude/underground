<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Carbon\CarbonImmutable;
use Domain\Payments\Gateway\ProviderStatus;
use Domain\Payments\GatewaySelector;
use Domain\Payments\PaymentIntent;
use Domain\Payments\PaymentIntentRepository;
use Domain\Payments\PaymentStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;
use Throwable;

/**
 * The only path that credits a payment: the intent row is locked, the provider is re-queried, and
 * the provider's answer (never a callback body) decides. Amount or currency mismatches and late
 * successes on closed intents go to the reconciliation queue instead of being credited.
 */
final readonly class ConfirmPaymentHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private GatewaySelector $gateways,
        private Outbox $outbox,
    ) {}

    public function __invoke(ConfirmPayment $command): string
    {
        $intent = $this->intents->get($command->intentId, lock: true)
            ?? throw RuleViolation::notFound('Payment not found.');
        $intent->actingAs(null);

        if ($intent->status() === PaymentStatus::Refunded || $intent->status() === PaymentStatus::Succeeded) {
            return $intent->status()->value;
        }

        $status = $intent->providerReference === null ? null : $this->query($intent);

        if ($status?->status === ProviderStatus::SUCCEEDED) {
            $this->applySuccess($intent, $status);
        } elseif ($status?->status === ProviderStatus::FAILED && $intent->status()->isOpen()) {
            $intent->fail(mb_substr($status->failureReason ?? 'declined', 0, 255));
        } elseif ($command->expireIfStale && $intent->status()->isOpen() && $intent->isExpiredAt(CarbonImmutable::now())) {
            $intent->expire();
        }

        $this->intents->save($intent);
        $this->outbox->record(...$intent->releaseEvents());

        return $intent->status()->value;
    }

    private function query(PaymentIntent $intent): ?ProviderStatus
    {
        try {
            $status = $this->gateways->gateway($intent->provider)->fetchStatus((string) $intent->providerReference);
            $this->intents->recordAttempt($intent->id, 'status', true, $status->raw + ['status' => $status->status]);

            return $status;
        } catch (Throwable $e) {
            report($e);
            $this->intents->recordAttempt($intent->id, 'status', false, [], $e::class.': '.$e->getMessage());

            return null;
        }
    }

    private function applySuccess(PaymentIntent $intent, ProviderStatus $status): void
    {
        $details = [
            'expected_amount_minor' => $intent->amountMinor,
            'expected_currency' => $intent->currency,
            'provider_amount_minor' => $status->amountMinor,
            'provider_currency' => $status->currency,
            'provider_transaction_id' => $status->providerTransactionId,
            'intent_status' => $intent->status()->value,
        ];

        if (! $intent->status()->isOpen()) {
            $this->openOnce($intent, 'late_success', $details);

            return;
        }

        // A provider that does not report the amount cannot prove the payer paid in full:
        // never credit on a missing amount (Orange reports the amount it was queried with).
        $amountMatches = $status->amountMinor !== null && $status->amountMinor === $intent->amountMinor;
        $currencyMatches = $status->currency === null || strtoupper($status->currency) === $intent->currency;

        if (! $amountMatches || ! $currencyMatches) {
            $this->openOnce($intent, 'amount_mismatch', $details);

            return;
        }

        // The payable was already settled by another payment: the money is real but must be refunded.
        // It is credited (so it can be refunded) as a duplicate: booked to suspense, never revenue (M1).
        $duplicateOf = InitiatePaymentHandler::isSingleSettlement($intent->payableType)
            ? $this->intents->settledSiblingId($intent->payableType, $intent->payableId, $intent->id)
            : null;
        if ($duplicateOf !== null) {
            $this->openOnce($intent, 'duplicate_settlement', $details + ['duplicate_of' => $duplicateOf, 'refund_due' => true]);
        }

        $intent->succeed($status->providerTransactionId, CarbonImmutable::now(), duplicateOf: $duplicateOf);
    }

    /** @param array<string, mixed> $details */
    private function openOnce(PaymentIntent $intent, string $kind, array $details): void
    {
        if (! $this->intents->hasOpenException($intent->id, $kind)) {
            $this->intents->openException($intent->id, $intent->provider, $kind, $details);
        }
    }
}
