<?php

declare(strict_types=1);

namespace Application\Benefits\Support;

use DateTimeImmutable;
use Domain\Benefits\BenefitEligibility;
use Domain\Benefits\Eligibility;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Benefits\VoucherStatus;
use Domain\Shared\Contracts\CompanyStanding;
use Illuminate\Support\Facades\DB;
use Infrastructure\Benefits\Models\Benefit;

/** Eligibility of one member for many benefits, reading their tier, standing and claims once. */
final class MemberEligibility
{
    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly CompanyStanding $standing,
        private readonly BenefitEligibility $rules,
    ) {}

    /**
     * @param  iterable<Benefit>  $benefits
     * @return array<int, Eligibility> benefit id => eligibility
     */
    public function for(int $memberId, iterable $benefits): array
    {
        $rank = $this->tiers->rankOf($memberId);
        $good = $this->standing->isInGoodStanding($memberId);
        $now = new DateTimeImmutable;
        $list = collect($benefits);

        $claims = DB::table('benefit_vouchers')
            ->where('user_id', $memberId)
            ->whereIn('benefit_id', $list->pluck('id')->all())
            ->where('status', '!=', VoucherStatus::Cancelled->value)
            ->selectRaw('benefit_id, count(*) as n')
            ->groupBy('benefit_id')
            ->pluck('n', 'benefit_id');

        $out = [];
        foreach ($list as $benefit) {
            $out[$benefit->id] = $this->rules->assess($benefit->terms(), $rank, $good, (int) ($claims[$benefit->id] ?? 0), $now);
        }

        return $out;
    }

    public function rankOf(int $memberId): int
    {
        return $this->tiers->rankOf($memberId);
    }
}
