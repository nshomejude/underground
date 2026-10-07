<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Infrastructure\Investment\Models\FinancialReport;

/** Validation rules and labels for an annual financial report. */
final class FinancialInput
{
    public const LABELS = [
        'revenue_minor' => 'Revenue / turnover',
        'cost_of_sales_minor' => 'Cost of sales',
        'operating_expenses_minor' => 'Operating expenses',
        'net_profit_minor' => 'Profit before tax',
        'employees' => 'Employees',
        'exports_minor' => 'Exports',
        'investment_minor' => 'Investment made',
    ];

    public static function minYear(): int
    {
        return 1990;
    }

    public static function maxYear(): int
    {
        return (int) now()->year;
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $money = ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'];

        return [
            'currency' => ['sometimes', 'string', 'size:3', 'alpha', 'uppercase'],
            'revenue_minor' => $money,
            'cost_of_sales_minor' => $money,
            'operating_expenses_minor' => $money,
            'net_profit_minor' => ['sometimes', 'nullable', 'integer', 'min:-9000000000000000', 'max:9000000000000000'],
            'employees' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'exports_minor' => $money,
            'investment_minor' => $money,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function columns(array $input): array
    {
        return array_intersect_key($input, array_flip([...FinancialReport::FIGURES, 'currency']));
    }
}
