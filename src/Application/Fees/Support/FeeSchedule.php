<?php

declare(strict_types=1);

namespace Application\Fees\Support;

use Domain\Fees\FeeCode;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Fees\FeePriceRecord;

/**
 * Read model of what FECAPME charges: per tier the registration fee (tier_fees) and the
 * membership fee (= the dues schedule amount for the year), plus the flat printing prices.
 * A zero amount means "not configured yet" and is flagged to staff.
 */
final class FeeSchedule
{
    /** @return list<array{tier: string, name: string, registration_fee_minor: int, membership_fee_minor: int, currency: string, year: int, configured: bool}> */
    public function tiers(?int $year = null): array
    {
        $year ??= (int) now()->format('Y');

        $rows = DB::table('membership_tiers as t')
            ->leftJoin('tier_fees as f', 'f.tier_slug', '=', 't.slug')
            ->leftJoin('dues_schedules as d', function ($join) use ($year): void {
                $join->on('d.tier_slug', '=', 't.slug')->where('d.year', '=', $year);
            })
            ->orderBy('t.position')->orderBy('t.id')
            ->get(['t.slug', 't.name', 'f.registration_fee_minor', 'd.amount_minor']);

        $out = [];
        foreach ($rows as $row) {
            $registration = (int) ($row->registration_fee_minor ?? 0);
            $membership = (int) ($row->amount_minor ?? 0);
            $out[] = [
                'tier' => (string) $row->slug,
                'name' => (string) $row->name,
                'registration_fee_minor' => $registration,
                'membership_fee_minor' => $membership,
                'currency' => 'XAF',
                'year' => $year,
                'configured' => $registration > 0 && $membership > 0,
            ];
        }

        return $out;
    }

    public function registrationFee(string $tierSlug): int
    {
        return (int) (DB::table('tier_fees')->where('tier_slug', $tierSlug)->value('registration_fee_minor') ?? 0);
    }

    /** @return list<array{code: string, label: string, amount_minor: int, currency: string}> */
    public function printing(): array
    {
        return FeePriceRecord::query()->whereIn('code', FeeCode::PRINTING)->orderBy('id')->get()
            ->map(static fn (FeePriceRecord $p): array => [
                'code' => (string) $p->code, 'label' => (string) $p->label, 'amount_minor' => (int) $p->amount_minor, 'currency' => (string) $p->currency,
            ])->values()->all();
    }

    /** @return array{amount_minor: int, currency: string} */
    public function price(string $code): array
    {
        $row = FeePriceRecord::query()->where('code', $code)->first();
        if ($row === null || (int) $row->amount_minor <= 0) {
            throw RuleViolation::invalid('This printing option is not available.', 'fee_code');
        }

        return ['amount_minor' => (int) $row->amount_minor, 'currency' => (string) $row->currency];
    }
}
