<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeesGuard;
use Application\Fees\Support\PrintTransitions;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;

final class AdvancePrintRequestHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly PrintTransitions $transitions,
    ) {}

    public function __invoke(AdvancePrintRequest $command): void
    {
        $this->guard->assertAdmin($command->actorId);

        if (! in_array($command->status, PrintRequestStatus::ADMIN_TARGETS, true)) {
            throw RuleViolation::invalid('Choose a fulfilment status.', 'status');
        }
        $target = PrintRequestStatus::from($command->status);

        $request = PrintRequestRecord::query()->lockForUpdate()->find($command->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');

        if ($target === PrintRequestStatus::Collected && $request->delivery_method !== 'pickup') {
            throw RuleViolation::conflict('This request is delivered, not collected.', 'status');
        }
        if ($target === PrintRequestStatus::Delivered && $request->delivery_method !== 'delivery') {
            throw RuleViolation::conflict('This request is collected at the office, not delivered.', 'status');
        }

        $attributes = $target === PrintRequestStatus::Cancelled ? ['cancel_reason' => $command->note === null ? 'Cancelled by staff.' : mb_substr($command->note, 0, 500)] : [];
        $this->transitions->move($request, $target, $command->actorId, $command->note, $attributes);
    }
}
