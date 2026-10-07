<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeesGuard;
use Domain\Fees\Events\FeePriceUpdated;
use Domain\Fees\FeeCode;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\FeePriceRecord;
use Shared\Outbox\Outbox;

final class SaveFeePriceHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SaveFeePrice $command): void
    {
        $this->guard->assertAdmin($command->actorId);

        if (! FeeCode::isPrinting($command->code)) {
            throw RuleViolation::invalid('Only printing prices are set here.', 'code');
        }
        if ($command->amountMinor < 1 || $command->amountMinor > 100_000_000) {
            throw RuleViolation::invalid('Enter a price in whole FCFA.', 'amount_minor');
        }

        $record = FeePriceRecord::query()->where('code', $command->code)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Fee not found.');
        $before = (int) $record->amount_minor;
        if ($before === $command->amountMinor) {
            return;
        }

        $record->update(['amount_minor' => $command->amountMinor]);
        $this->guard->history('fee', $command->code, 'price_changed', (string) $before, (string) $command->amountMinor, $command->actorId);
        $this->outbox->record(new FeePriceUpdated($command->code, (string) $command->actorId, [
            'fee_code' => $command->code, 'scope' => 'flat', 'from_minor' => $before, 'to_minor' => $command->amountMinor,
            'currency' => (string) $record->currency, 'actor_id' => $command->actorId,
        ]));
    }
}
