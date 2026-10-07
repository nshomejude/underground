<?php

declare(strict_types=1);

return [
    // Yearly financial-report reminders (financials:remind).
    'reminder_cron' => env('INVESTMENT_REMINDER_CRON', '0 9 15 1,4 *'),

    /*
    | Partner-facing growth aggregates (CompanyGrowth for approved investors / partners).
    | They are served from a periodic snapshot (investment:snapshot-growth), never live,
    | so a single new submission cannot be isolated by polling before and after it.
    */
    'growth' => [
        // A bucket is suppressed when one company holds more than this share (%) of its
        // revenue or of its absolute net profit (dominance rule).
        'dominance_pct' => (float) env('INVESTMENT_GROWTH_DOMINANCE_PCT', 50),
        // Totals and medians shown to partners are rounded to this many minor units (XAF: 1 000 000 = 1 M XAF).
        'rounding_minor' => (int) env('INVESTMENT_GROWTH_ROUNDING_MINOR', 1_000_000),
        // Employees totals are rounded to this step for partners.
        'rounding_employees' => (int) env('INVESTMENT_GROWTH_ROUNDING_EMPLOYEES', 10),
        // When the partner snapshot is rebuilt.
        'snapshot_cron' => env('INVESTMENT_GROWTH_SNAPSHOT_CRON', '30 2 * * 1'),
    ],
];
