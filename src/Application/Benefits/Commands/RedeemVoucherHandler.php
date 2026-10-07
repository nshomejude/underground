<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

use Application\Benefits\Support\VoucherCodes;
use Domain\Benefits\Events\VoucherRedeemed;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Benefits\VoucherStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Benefits\Models\Voucher;
use Shared\Outbox\Outbox;

final class RedeemVoucherHandler
{
    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RedeemVoucher $command): int
    {
        $voucher = Voucher::query()
            ->with('benefit.partner')
            ->where('code', VoucherCodes::normalise($command->code))
            ->lockForUpdate()
            ->first();

        // Only staff and the benefit's own partner learn that a code exists.
        if ($voucher === null || ! $this->mayRedeem($command->actorId, $voucher)) {
            throw RuleViolation::notFound('Voucher not found.');
        }

        if ($voucher->status === VoucherStatus::Redeemed) {
            throw RuleViolation::conflict('This voucher has already been redeemed.', 'code');
        }
        if ($voucher->status === VoucherStatus::Cancelled) {
            throw RuleViolation::conflict('This voucher has been cancelled.', 'code');
        }
        if ($voucher->isExpired()) {
            throw RuleViolation::conflict('This voucher has expired.', 'code');
        }

        $voucher->forceFill([
            'status' => VoucherStatus::Redeemed,
            'redeemed_at' => now(),
            'redeemed_by' => $command->actorId,
            'redemption_note' => $command->note,
        ])->save();

        DB::table('benefit_history')->insert([
            'subject_type' => 'voucher',
            'subject_id' => $voucher->id,
            'actor_id' => $command->actorId,
            'action' => 'redeemed',
            'details' => json_encode(['benefit_id' => $voucher->benefit_id], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->outbox->record(VoucherRedeemed::of(
            $voucher->id, $voucher->benefit_id, $voucher->user_id, $voucher->benefit->partner_id, $command->actorId,
        ));

        return $voucher->id;
    }

    private function mayRedeem(int $actorId, Voucher $voucher): bool
    {
        $partner = $voucher->benefit->partner;

        return $this->tiers->isAdmin($actorId) || ($partner->is_active && $partner->user_id === $actorId);
    }
}
