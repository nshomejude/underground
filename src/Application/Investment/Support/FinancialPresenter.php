<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Domain\Investment\Growth\GrowthMath;
use Infrastructure\Investment\Models\FinancialReport;
use Infrastructure\Investment\Models\FinancialRevision;

final class FinancialPresenter
{
    /** @return array<string, mixed> */
    public static function report(FinancialReport $r, bool $withRevisions = false): array
    {
        $out = [
            'id' => $r->id,
            'company_id' => $r->company_id,
            'fiscal_year' => $r->fiscal_year,
            'currency' => $r->currency,
            'status' => $r->status,
            'revision' => $r->revision,
            'has_attachment' => $r->attachment_path !== null,
            'attachment_name' => $r->attachment_name,
            'submitted_at' => $r->submitted_at?->toIso8601String(),
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'review_note' => $r->review_note,
        ];

        foreach (FinancialReport::FIGURES as $column) {
            $out[$column] = $r->{$column};
        }

        if ($withRevisions) {
            $out['revisions'] = $r->revisions->map(fn (FinancialRevision $v): array => [
                'revision' => $v->revision, 'status' => $v->status, 'figures' => $v->snapshot, 'archived_at' => $v->created_at?->toIso8601String(),
            ])->all();
        }

        return $out;
    }

    /**
     * Revenue trend for a set of one company's reports (submitted or acknowledged ones only).
     *
     * @param  iterable<FinancialReport>  $reports
     * @return array{series: array<int, array{value: int|null, yoy: float|null}>, cagr: float|null, net_profit: array<int, int|null>}
     */
    public static function trend(iterable $reports): array
    {
        $revenue = [];
        $profit = [];

        foreach ($reports as $r) {
            if (in_array($r->status, ['submitted', 'acknowledged'], true)) {
                $revenue[$r->fiscal_year] = $r->revenue_minor;
                $profit[$r->fiscal_year] = $r->net_profit_minor;
            }
        }

        ksort($revenue);
        ksort($profit);
        $years = array_keys($revenue);
        $cagr = count($years) >= 2
            ? GrowthMath::cagr($revenue[$years[0]], $revenue[$years[count($years) - 1]], $years[count($years) - 1] - $years[0])
            : null;

        return ['series' => GrowthMath::series($revenue), 'cagr' => $cagr, 'net_profit' => $profit];
    }
}
