<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use App\Models\User;
use Application\Fees\Support\FeeSchedule;
use Application\Fees\Support\FeesGuard;
use Application\Fees\Support\PrintEligibility;
use Application\Fees\Support\PrintPayment;
use Domain\Fees\Events\PrintRequestCreated;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Outbox\Outbox;

final class CreatePrintRequestHandler
{
    public function __construct(
        private readonly FeeSchedule $fees,
        private readonly PrintEligibility $eligibility,
        private readonly PrintPayment $payment,
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    /** @return array{request_id: int, intent_id: string} */
    public function __invoke(CreatePrintRequest $command): array
    {
        $user = User::query()->find($command->userId) ?? throw RuleViolation::notFound();
        $document = PrintDocument::tryFrom($command->document)
            ?? throw RuleViolation::invalid('Choose a document to print.', 'document');

        if (! $document->allows($command->feeCode)) {
            throw RuleViolation::invalid('This printing option does not apply to that document.', 'fee_code');
        }

        $reference = $document->needsReference() ? $command->documentRef : null;
        $this->eligibility->assert($user, $document, $reference);

        $method = $command->deliveryMethod === 'delivery' ? 'delivery' : 'pickup';
        $address = $command->deliveryAddress === null ? null : trim($command->deliveryAddress);
        $phone = $command->deliveryPhone === null ? null : trim($command->deliveryPhone);
        if ($method === 'delivery' && ($address === null || $address === '')) {
            throw RuleViolation::invalid('Give a delivery address.', 'delivery_address');
        }
        if ($method === 'delivery' && ($phone === null || $phone === '')) {
            throw RuleViolation::invalid('Give a phone number for the delivery.', 'delivery_phone');
        }

        $price = $this->fees->price($command->feeCode);

        $request = PrintRequestRecord::query()->create([
            'user_id' => $user->id,
            'document' => $document->value,
            'document_ref' => $reference,
            'fee_code' => $command->feeCode,
            'amount_minor' => $price['amount_minor'],
            'currency' => $price['currency'],
            'status' => PrintRequestStatus::PendingPayment->value,
            'delivery_method' => $method,
            'delivery_address' => $method === 'delivery' ? mb_substr((string) $address, 0, 500) : null,
            'delivery_phone' => $method === 'delivery' ? mb_substr((string) $phone, 0, 32) : null,
        ]);

        $this->guard->history('print_request', $request->id, 'created', null, PrintRequestStatus::PendingPayment->value, $user->id);
        $this->outbox->record(new PrintRequestCreated((string) $request->id, (string) $user->id, [
            'request_id' => (string) $request->id,
            'member_id' => $user->id,
            'document' => $document->value,
            'fee_code' => $command->feeCode,
            'amount_minor' => $price['amount_minor'],
            'currency' => $price['currency'],
        ]));

        $intentId = $this->payment->start($request, $command->msisdn, $command->channel, $command->idempotencyKey);

        return ['request_id' => (int) $request->id, 'intent_id' => $intentId];
    }
}
