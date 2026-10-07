<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentPolicy;
use Carbon\CarbonImmutable;
use Domain\Payments\PaymentIntentRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final readonly class RecordRefundHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private PaymentPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function __invoke(RecordRefund $command): void
    {
        $this->policy->authorizeFinance((string) $command->actorId);

        if (trim($command->reason) === '') {
            throw RuleViolation::invalid('A reason is required.', 'reason');
        }

        $intent = $this->intents->get($command->intentId, lock: true) ?? throw RuleViolation::notFound('Payment not found.');
        $intent->actingAs((string) $command->actorId)
            ->refund($command->amountMinor, CarbonImmutable::now(), mb_substr(trim($command->reason), 0, 500));

        $this->intents->save($intent);
        $this->outbox->record(...$intent->releaseEvents());
    }
}
