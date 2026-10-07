<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

use Application\Benefits\Support\VoucherCodes;
use DateTimeImmutable;
use Domain\Benefits\BenefitEligibility;
use Domain\Benefits\BenefitStatus;
use Domain\Benefits\Events\VoucherClaimed;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Benefits\VoucherStatus;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\Voucher;
use Shared\Outbox\Outbox;

final class ClaimBenefitHandler
{
    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly CompanyStanding $standing,
        private readonly BenefitEligibility $eligibility,
        private readonly VoucherCodes $codes,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ClaimBenefit $command): int
    {
        // The benefit row lock serialises claims, so the per-member and total caps cannot be overrun.
        $benefit = Benefit::query()->with('partner')->lockForUpdate()->find($command->benefitId);

        if ($benefit === null || in_array($benefit->status, [BenefitStatus::Draft, BenefitStatus::Archived], true) || ! $benefit->partner->is_active) {
            throw RuleViolation::notFound('Benefit not found.');
        }

        $claimed = Voucher::query()
            ->where('benefit_id', $benefit->id)
            ->where('user_id', $command->memberId)
            ->where('status', '!=', VoucherStatus::Cancelled->value)
            ->count();

        $result = $this->eligibility->assess(
            $benefit->terms(),
            $this->tiers->rankOf($command->memberId),
            $this->standing->isInGoodStanding($command->memberId),
            $claimed,
            new DateTimeImmutable,
        );

        if (! $result->eligible) {
            throw in_array($result->reason, ['tier', 'standing', 'not_member'], true)
                ? RuleViolation::forbidden((string) $result->message)
                : RuleViolation::conflict((string) $result->message);
        }

        $voucher = Voucher::query()->create([
            'benefit_id' => $benefit->id,
            'user_id' => $command->memberId,
            'code' => $this->codes->code(),
            'verify_token' => $this->codes->token(),
            'status' => VoucherStatus::Issued,
            'issued_at' => now(),
            'expires_at' => $benefit->ends_at,
        ]);

        $benefit->increment('claimed_count');

        $this->outbox->record(VoucherClaimed::of($voucher->id, $benefit->id, $command->memberId, $benefit->partner_id));

        return $voucher->id;
    }
}
