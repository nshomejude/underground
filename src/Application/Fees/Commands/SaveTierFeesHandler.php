<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Dues\Commands\SaveDuesSchedule;
use Application\Fees\Support\FeesGuard;
use Domain\Fees\Events\FeePriceUpdated;
use Domain\Fees\FeeCode;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Infrastructure\Persistence\Eloquent\Fees\TierFeeRecord;
use Shared\Bus\CommandBus;
use Shared\Outbox\Outbox;

/**
 * One place to price a tier: the registration fee lives in tier_fees, the membership fee
 * IS the dues schedule of that tier and year (created or updated through the dues command).
 */
final class SaveTierFeesHandler
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly CommandBus $commands,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SaveTierFees $command): void
    {
        $this->guard->assertAdmin($command->actorId);

        if (! DB::table('membership_tiers')->where('slug', $command->tierSlug)->exists()) {
            throw RuleViolation::invalid('Unknown membership tier.', 'tier_slug');
        }
        if ($command->registrationFeeMinor < 0 || $command->registrationFeeMinor > 1_000_000_000) {
            throw RuleViolation::invalid('Enter a registration fee in whole FCFA.', 'registration_fee_minor');
        }
        if ($command->membershipFeeMinor !== null && ($command->membershipFeeMinor < 0 || $command->membershipFeeMinor > 1_000_000_000)) {
            throw RuleViolation::invalid('Enter a membership fee in whole FCFA.', 'membership_fee_minor');
        }
        if ($command->year < 2000 || $command->year > 2100) {
            throw RuleViolation::invalid('Enter a valid year.', 'year');
        }

        $record = TierFeeRecord::query()->where('tier_slug', $command->tierSlug)->lockForUpdate()->first()
            ?? new TierFeeRecord(['tier_slug' => $command->tierSlug, 'currency' => 'XAF', 'registration_fee_minor' => 0]);
        $before = (int) $record->registration_fee_minor;

        if (! $record->exists || $before !== $command->registrationFeeMinor) {
            $record->registration_fee_minor = $command->registrationFeeMinor;
            $record->save();
            $this->audit(FeeCode::REGISTRATION, $command->tierSlug, $before, $command->registrationFeeMinor, $command->actorId);
        }

        if ($command->membershipFeeMinor !== null && $command->membershipFeeMinor > 0) {
            $schedule = DuesScheduleRecord::query()->where('tier_slug', $command->tierSlug)->where('year', $command->year)->lockForUpdate()->first();
            $previous = (int) ($schedule?->amount_minor ?? 0);
            if ($previous !== $command->membershipFeeMinor) {
                $this->commands->dispatch(new SaveDuesSchedule(
                    scheduleId: $schedule?->id === null ? null : (int) $schedule->id,
                    tierSlug: $command->tierSlug,
                    year: $command->year,
                    amountMinor: $command->membershipFeeMinor,
                    currency: 'XAF',
                    dueDate: $schedule?->due_date?->format('Y-m-d') ?? $command->year.'-03-31',
                    graceDays: (int) ($schedule?->grace_days ?? 30),
                ));
                $this->audit(FeeCode::MEMBERSHIP, $command->tierSlug.'/'.$command->year, $previous, $command->membershipFeeMinor, $command->actorId);
            }
        }
    }

    private function audit(string $code, string $subject, int $from, int $to, int $actorId): void
    {
        $this->guard->history('fee', $code.':'.$subject, 'price_changed', (string) $from, (string) $to, $actorId);
        $this->outbox->record(new FeePriceUpdated($code.':'.$subject, (string) $actorId, [
            'fee_code' => $code, 'scope' => $subject, 'from_minor' => $from, 'to_minor' => $to, 'currency' => 'XAF', 'actor_id' => $actorId,
        ]));
    }
}
