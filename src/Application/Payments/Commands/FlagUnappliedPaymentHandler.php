<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Domain\Payments\PaymentIntentRepository;

final readonly class FlagUnappliedPaymentHandler
{
    public function __construct(private PaymentIntentRepository $intents) {}

    public function __invoke(FlagUnappliedPayment $command): void
    {
        $p = $command->payment;
        $intentId = (string) ($p['intent_id'] ?? '');
        if ($intentId === '') {
            return;
        }

        // Payments already flagged this one as a duplicate settlement: nothing more to add.
        if ($this->intents->hasOpenException($intentId, 'duplicate_settlement') || $this->intents->hasOpenException($intentId, 'unapplied_payment')) {
            return;
        }

        // An intent unknown to Payments (foreign or replayed event) is still queued, by reference only.
        $known = $this->intents->get($intentId) !== null;

        $this->intents->openException($known ? $intentId : null, (string) ($p['provider'] ?? 'unknown'), 'unapplied_payment', [
            'intent_id' => $intentId,
            'reason' => mb_substr($command->reason, 0, 255),
            'purpose' => $p['purpose'] ?? null,
            'payable_type' => $p['payable_type'] ?? null,
            'payable_id' => $p['payable_id'] ?? null,
            'amount_minor' => $p['amount_minor'] ?? null,
            'currency' => $p['currency'] ?? null,
            'refund_due' => true,
        ]);
    }
}
