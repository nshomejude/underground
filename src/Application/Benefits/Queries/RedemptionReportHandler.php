<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

use Domain\Benefits\Ports\MemberTiers;
use Domain\Benefits\VoucherStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Carbon;
use Infrastructure\Benefits\Models\Voucher;

final class RedemptionReportHandler
{
    public function __construct(private readonly MemberTiers $tiers) {}

    /**
     * Month buckets are computed in PHP so the report is identical on sqlite and PostgreSQL.
     * Estimated value: a fixed-value benefit (discount_fixed / free_service) counts its value per
     * redemption; percentage discounts have no fixed value and count 0.
     *
     * @return list<array{partner: string, month: string, claimed: int, redeemed: int, value_minor: int, currency: string}>
     */
    public function __invoke(RedemptionReport $query): array
    {
        if (! $this->tiers->isAdmin($query->actorId)) {
            throw RuleViolation::forbidden('Only staff may read the redemption report.');
        }

        $from = Carbon::parse($query->from)->startOfDay();
        $to = Carbon::parse($query->to)->endOfDay();
        $rows = [];

        Voucher::query()
            ->with('benefit.partner')
            ->where(fn ($q) => $q->whereBetween('issued_at', [$from, $to])->orWhereBetween('redeemed_at', [$from, $to]))
            ->orderBy('id')
            ->chunk(500, function ($vouchers) use (&$rows, $from, $to): void {
                foreach ($vouchers as $v) {
                    $partner = $v->benefit->partner->name;
                    $currency = $v->benefit->currency;

                    if ($v->issued_at->between($from, $to)) {
                        $row = &$this->bucket($rows, $partner, $v->issued_at->format('Y-m'), $currency);
                        $row['claimed']++;
                        unset($row);
                    }
                    if ($v->status === VoucherStatus::Redeemed && $v->redeemed_at !== null && $v->redeemed_at->between($from, $to)) {
                        $row = &$this->bucket($rows, $partner, $v->redeemed_at->format('Y-m'), $currency);
                        $row['redeemed']++;
                        $row['value_minor'] += in_array($v->benefit->kind, ['discount_fixed', 'free_service'], true) ? (int) $v->benefit->value : 0;
                        unset($row);
                    }
                }
            });

        ksort($rows);

        return array_values($rows);
    }

    /** @param array<string, array<string, mixed>> $rows @return array<string, mixed> */
    private function &bucket(array &$rows, string $partner, string $month, string $currency): array
    {
        $key = $month.'|'.$partner.'|'.$currency;
        $rows[$key] ??= ['partner' => $partner, 'month' => $month, 'claimed' => 0, 'redeemed' => 0, 'value_minor' => 0, 'currency' => $currency];

        return $rows[$key];
    }
}
