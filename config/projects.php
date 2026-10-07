<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Projects transparency (ERP agent 9)
|--------------------------------------------------------------------------
| Amounts are integer minor units (XAF has none: 5000 XAF = 5000).
*/

return [
    'currency' => env('PROJECTS_CURRENCY', 'XAF'),

    'min_contribution_minor' => (int) env('PROJECTS_MIN_CONTRIBUTION_MINOR', 500),
    'max_contribution_minor' => (int) env('PROJECTS_MAX_CONTRIBUTION_MINOR', 50_000_000),

    // Maker-checker: expenses above this need a second finance admin's approval.
    'expense_second_approval_minor' => (int) env('PROJECTS_EXPENSE_SECOND_APPROVAL_MINOR', 1_000_000),

    // Disk for update attachments (public) and expense receipts (served through a controller).
    'disk' => env('PROJECTS_DISK', 'public'),
    'receipts_disk' => env('PROJECTS_RECEIPTS_DISK', 'local'),
];
