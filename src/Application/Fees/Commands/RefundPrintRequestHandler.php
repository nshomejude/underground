<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeesGuard;
use Application\Fees\Support\PrintTransitions;
use Application\Payments\Commands\RecordRefund;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Bus\CommandBus;

/** Cancel a paid request: the refund is recorded by the Payments context in the same transaction. */
final class RefundPrintRequestHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly PrintTransitions $transitions,
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(RefundPrintRequest $command): void
    {
        $this->guard->assertFinance($command->actorId);
        $reason = trim($command->reason);
        if ($reason === '') {
            throw RuleViolation::invalid('A reason is required.', 'reason');
        }

        $request = PrintRequestRecord::query()->lockForUpdate()->find($command->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');
        PrintRequestStatus::from((string) $request->status)->assertCanBecome(PrintRequestStatus::Refunded);

        if ($request->intent_id === null) {
            throw RuleViolation::conflict('No payment to refund.', 'status');
        }

        $this->commands->dispatch(new RecordRefund((string) $request->intent_id, $command->actorId, (int) $request->amount_minor, $reason));
        $this->transitions->move($request, PrintRequestStatus::Refunded, $command->actorId, $reason, ['cancel_reason' => mb_substr($reason, 0, 500)]);
    }
}
