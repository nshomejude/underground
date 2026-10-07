<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentSweep;
use Carbon\CarbonImmutable;
use Domain\Payments\PaymentIntentRepository;

final readonly class ReconcilePaymentsHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private PaymentSweep $sweep,
    ) {}

    public function __invoke(ReconcilePayments $command): int
    {
        $minutes = max(1, (int) config('payments.reconcile_after_minutes', 10));
        $ids = $this->intents->openIdsUpdatedBefore(CarbonImmutable::now()->modify("-{$minutes} minutes"), $command->limit);

        return $this->sweep->confirmEach($ids, expireIfStale: true);
    }
}
