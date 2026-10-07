<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\PrintTransitions;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;

/** Members may cancel only before paying; a paid request is cancelled by staff with a refund. */
final class CancelPrintRequestHandler
{
    public function __construct(private readonly PrintTransitions $transitions) {}

    public function __invoke(CancelPrintRequest $command): void
    {
        $request = PrintRequestRecord::query()->where('user_id', $command->userId)->lockForUpdate()->find($command->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');

        if ($request->status !== PrintRequestStatus::PendingPayment->value) {
            throw RuleViolation::conflict('Paid requests are cancelled by FECAPME staff, who refund you.', 'status');
        }

        $this->transitions->move($request, PrintRequestStatus::Cancelled, $command->userId, 'Cancelled by the member.', ['cancel_reason' => 'Cancelled by the member.']);
    }
}
