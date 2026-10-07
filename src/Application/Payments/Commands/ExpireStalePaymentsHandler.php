<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentSweep;
use Carbon\CarbonImmutable;
use Domain\Payments\PaymentIntentRepository;

final readonly class ExpireStalePaymentsHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private PaymentSweep $sweep,
    ) {}

    public function __invoke(ExpireStalePayments $command): int
    {
        return $this->sweep->confirmEach($this->intents->expiredOpenIds(CarbonImmutable::now(), $command->limit), expireIfStale: true);
    }
}
