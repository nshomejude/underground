<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\PrintPayment;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;

final class PayPrintRequestHandler
{
    public function __construct(private readonly PrintPayment $payment) {}

    public function __invoke(PayPrintRequest $command): string
    {
        $request = PrintRequestRecord::query()->where('user_id', $command->userId)->lockForUpdate()->find($command->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');

        if ($request->status !== PrintRequestStatus::PendingPayment->value) {
            throw RuleViolation::conflict('This print request is not waiting for payment.', 'status');
        }

        return $this->payment->start($request, $command->msisdn, $command->channel, $command->idempotencyKey);
    }
}
