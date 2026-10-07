<?php

declare(strict_types=1);

namespace Application\Benefits\Support;

use Domain\Benefits\Eligibility;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\Voucher;

/** The member-facing (and API) shape of benefits and vouchers. */
final class BenefitPresenter
{
    /** @return array<string, mixed> */
    public static function benefit(Benefit $benefit, ?Eligibility $eligibility = null): array
    {
        return [
            'id' => $benefit->id,
            'slug' => $benefit->slug,
            'title' => $benefit->title,
            'category' => $benefit->category,
            'summary' => $benefit->summary,
            'description' => $benefit->description,
            'terms' => $benefit->terms,
            'kind' => $benefit->kind,
            'value' => $benefit->value,
            'currency' => $benefit->currency,
            'partner' => ['name' => $benefit->partner->name, 'slug' => $benefit->partner->slug, 'website' => $benefit->partner->website],
            'min_tier_rank' => $benefit->min_tier_rank,
            'per_member_limit' => $benefit->per_member_limit,
            'remaining' => $benefit->terms()->remaining(),
            'starts_at' => $benefit->starts_at?->toIso8601String(),
            'ends_at' => $benefit->ends_at?->toIso8601String(),
        ] + ($eligibility === null ? [] : [
            'eligibility' => ['eligible' => $eligibility->eligible, 'reason' => $eligibility->reason, 'message' => $eligibility->message],
        ]);
    }

    /** @return array<string, mixed> */
    public static function voucher(Voucher $voucher): array
    {
        return [
            'id' => $voucher->id,
            'code' => $voucher->code,
            'status' => $voucher->displayStatus(),
            'benefit' => ['id' => $voucher->benefit->id, 'slug' => $voucher->benefit->slug, 'title' => $voucher->benefit->title, 'partner' => $voucher->benefit->partner->name],
            'verify_url' => $voucher->verificationUrl(),
            'issued_at' => $voucher->issued_at->toIso8601String(),
            'expires_at' => $voucher->expires_at?->toIso8601String(),
            'redeemed_at' => $voucher->redeemed_at?->toIso8601String(),
        ];
    }
}
