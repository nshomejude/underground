<?php

declare(strict_types=1);

namespace Application\Payments\Support;

use Application\Payments\Commands\ConfirmPayment;
use Application\Payments\Commands\ConfirmPaymentHandler;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Confirms intents one by one, each in its own (nested) transaction so one failure does not undo the rest. */
final readonly class PaymentSweep
{
    public function __construct(private ConfirmPaymentHandler $confirm) {}

    /** @param list<string> $ids */
    public function confirmEach(array $ids, bool $expireIfStale): int
    {
        $examined = 0;

        foreach ($ids as $id) {
            try {
                DB::transaction(fn () => ($this->confirm)(new ConfirmPayment($id, $expireIfStale)));
                $examined++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $examined;
    }
}
