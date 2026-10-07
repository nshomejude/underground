<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentPolicy;
use Domain\Payments\PaymentIntent;
use Domain\Payments\PaymentIntentRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Str;
use Shared\Outbox\Outbox;

final readonly class RecordManualPaymentHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private PaymentPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(RecordManualPayment $command): string
    {
        $this->policy->authorizeFinance((string) $command->recordedBy);

        if (! in_array($command->purpose, InitiatePayment::PURPOSES, true)) {
            throw RuleViolation::invalid('Unknown payment purpose.', 'purpose');
        }
        if (! in_array($command->method, RecordManualPayment::METHODS, true)) {
            throw RuleViolation::invalid('Choose cash or bank transfer.', 'method');
        }
        if (trim($command->payableType) === '' || trim($command->payableId) === '') {
            throw RuleViolation::invalid('The payable reference is invalid.', 'payable_id');
        }

        $intent = PaymentIntent::recordManual(
            id: $this->intents->nextId(),
            purpose: $command->purpose,
            payableType: $command->payableType,
            payableId: $command->payableId,
            payerUserId: $command->payerUserId,
            amountMinor: $command->amountMinor,
            currency: strtoupper($command->currency),
            method: $command->method,
            idempotencyKey: 'manual:'.Str::ulid(),
            description: mb_substr($command->description, 0, 255),
            recordedBy: $command->recordedBy,
            reason: mb_substr(trim($command->reason), 0, 500),
            attachmentPath: $command->attachmentPath,
            externalReference: $command->externalReference,
        );

        $this->intents->add($intent);
        $this->outbox->record(...$intent->releaseEvents());

        return $intent->id;
    }
}
