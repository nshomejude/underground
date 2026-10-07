<?php

/*
|--------------------------------------------------------------------------
| Accounting (double-entry ledger)
|--------------------------------------------------------------------------
| Two charts are seeded side by side: SYSCOHADA (revised, 2017) and SYCEBNL
| (OHADA accounting system for non-profit entities). The active chart is
| chosen by ACCOUNTING_CHART. Posting rules never name an account code: they
| name a LOGICAL account (e.g. "dues_revenue") that is mapped to a code here,
| per chart, so switching charts changes no code.
|
| IMPORTANT: every code below is a proposal and MUST be confirmed by FECAPME's
| chartered accountant before go-live (in particular the mobile-money clearing
| accounts, the dues/subscription revenue accounts and the restricted-fund
| ("fonds dédiés") accounts).
*/

return [
    'chart' => env('ACCOUNTING_CHART', 'syscohada'),

    'currency' => env('ACCOUNTING_CURRENCY', 'XAF'),

    // Days either side of a statement line's date in which auto-matching looks for a ledger line.
    'match_window_days' => (int) env('ACCOUNTING_MATCH_WINDOW_DAYS', 3),

    'journals' => [
        'VT' => 'Ventes / cotisations appelées',
        'CA' => 'Caisse',
        'BQ' => 'Banque',
        'MTN' => 'MTN Mobile Money',
        'OM' => 'Orange Money',
        'OD' => 'Opérations diverses',
    ],

    // Payment provider (payload "provider") => [logical clearing account, journal].
    'providers' => [
        'mtn_momo' => ['account' => 'mtn_clearing', 'journal' => 'MTN'],
        'mtn' => ['account' => 'mtn_clearing', 'journal' => 'MTN'],
        'orange_money' => ['account' => 'orange_clearing', 'journal' => 'OM'],
        'orange' => ['account' => 'orange_clearing', 'journal' => 'OM'],
        'cash' => ['account' => 'cash', 'journal' => 'CA'],
        '*' => ['account' => 'bank', 'journal' => 'BQ'],
    ],

    // Statement import source => logical account reconciled against.
    'statement_sources' => [
        'bank' => 'bank',
        'mtn' => 'mtn_clearing',
        'orange' => 'orange_clearing',
    ],

    /*
    | Logical account => code, per chart. TO BE CONFIRMED BY THE ACCOUNTANT.
    */
    'map' => [
        'syscohada' => [
            'opening_equity' => '1010',
            'result' => '1300',
            'project_restricted_funds' => '4770',
            'suppliers' => '4011',
            'member_receivables' => '4111',
            'payments_suspense' => '4710',
            'bank' => '5210',
            'mtn_clearing' => '5521',
            'orange_clearing' => '5522',
            'cash' => '5710',
            'bank_fees' => '6310',
            'project_expenses' => '6380',
            'dues_revenue' => '7061',
            'subscription_revenue' => '7062',
            'refunds' => '7090',
            'restricted_funds_released' => '7180',
        ],
        'sycebnl' => [
            'opening_equity' => '1020',
            'result' => '1300',
            'project_restricted_funds' => '1950',
            'suppliers' => '4011',
            'member_receivables' => '4111',
            'payments_suspense' => '4710',
            'bank' => '5210',
            'mtn_clearing' => '5521',
            'orange_clearing' => '5522',
            'cash' => '5710',
            'bank_fees' => '6310',
            'project_expenses' => '6380',
            'dues_revenue' => '7561',
            'subscription_revenue' => '7068',
            'refunds' => '7090',
            'restricted_funds_released' => '7590',
        ],
    ],
];
