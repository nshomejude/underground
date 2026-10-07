<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\PrintTransitions;
use Domain\Fees\Events\PrintRequestPaid;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Fees\MembershipCardIssuer;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Outbox\Outbox;

final class MarkPrintRequestPaidHandler
{
    public function __construct(
        private readonly PrintTransitions $transitions,
        private readonly MembershipCardIssuer $cards,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(MarkPrintRequestPaid $command): void
    {
        $request = PrintRequestRecord::query()->lockForUpdate()->find($command->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');

        $status = PrintRequestStatus::from((string) $request->status);
        if ($status->isPaid() || $status === PrintRequestStatus::Refunded) {
            if ((string) $request->intent_id === $command->intentId) {
                return; // a repeated settlement
            }

            // Another payment already settled it: this one is a double charge (M1).
            throw RuleViolation::conflict('This print request was already paid by another payment.', 'status');
        }
        if ($status !== PrintRequestStatus::PendingPayment) {
            throw RuleViolation::conflict('A '.$status->label().' print request cannot be paid.', 'status');
        }
        if ($command->amountMinor !== (int) $request->amount_minor || strtoupper($command->currency) !== $request->currency) {
            throw RuleViolation::invalid('The payment does not match the print request amount.', 'amount_minor');
        }

        $attributes = ['paid_at' => now(), 'intent_id' => $command->intentId];
        // A card to print must exist: generate the CR80 card PDF when none has been made yet.
        if ($request->document === PrintDocument::MembershipCard->value && $request->card_path === null) {
            $attributes['card_path'] = $this->cards->issueFor((int) $request->user_id, (int) $request->id);
        }

        $this->transitions->move($request, PrintRequestStatus::Paid, null, 'Payment received.', $attributes);
        $this->outbox->record(new PrintRequestPaid((string) $request->id, null, [
            'request_id' => (string) $request->id,
            'member_id' => (int) $request->user_id,
            'fee_code' => (string) $request->fee_code,
            'amount_minor' => (int) $request->amount_minor,
            'currency' => (string) $request->currency,
            'intent_id' => $command->intentId,
        ]));
    }
}
