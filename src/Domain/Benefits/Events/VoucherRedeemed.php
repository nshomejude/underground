<?php

declare(strict_types=1);

namespace Domain\Benefits\Events;

use Shared\Events\BaseDomainEvent;

/** benefits.voucher.redeemed.v1: voucher_id, benefit_id, member_id (+ additive partner_id, redeemed_by). */
final class VoucherRedeemed extends BaseDomainEvent
{
    public static function of(int $voucherId, int $benefitId, int $memberId, int $partnerId, int $redeemedBy): self
    {
        return new self((string) $voucherId, (string) $redeemedBy, [
            'voucher_id' => (string) $voucherId,
            'benefit_id' => (string) $benefitId,
            'member_id' => $memberId,
            'partner_id' => (string) $partnerId,
            'redeemed_by' => $redeemedBy,
        ]);
    }

    public function type(): string
    {
        return 'benefits.voucher.redeemed.v1';
    }

    public function aggregateType(): string
    {
        return 'benefit_voucher';
    }
}
