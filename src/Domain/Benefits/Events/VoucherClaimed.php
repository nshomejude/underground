<?php

declare(strict_types=1);

namespace Domain\Benefits\Events;

use Shared\Events\BaseDomainEvent;

/** benefits.voucher.claimed.v1: voucher_id, benefit_id, member_id, partner_id. */
final class VoucherClaimed extends BaseDomainEvent
{
    public static function of(int $voucherId, int $benefitId, int $memberId, int $partnerId): self
    {
        return new self((string) $voucherId, (string) $memberId, [
            'voucher_id' => (string) $voucherId,
            'benefit_id' => (string) $benefitId,
            'member_id' => $memberId,
            'partner_id' => (string) $partnerId,
        ]);
    }

    public function type(): string
    {
        return 'benefits.voucher.claimed.v1';
    }

    public function aggregateType(): string
    {
        return 'benefit_voucher';
    }
}
