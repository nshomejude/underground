<?php

/*
|--------------------------------------------------------------------------
| Revenue sharing (FECAPME / Opesware Technologies)
|--------------------------------------------------------------------------
| Every successful payment is split between beneficiaries by payment purpose.
| The residual beneficiary (FECAPME) takes whatever the others do not, so the
| shares always add up to the amount paid. These are the INITIAL rules seeded
| by the migration (effective 2000-01-01); later changes are made by finance
| admins in /admin/finance/revenue-share/rules and are versioned in the DB.
|
| Client requirement: Opesware takes 72% of registration and membership fees
| and 100% of printing fees; plan subscriptions split like membership fees
| (72/28). Donations and project contributions go 100% to FECAPME. All are
| client decisions (2026-10).
| An unknown purpose goes 100% to FECAPME and is flagged "unmapped".
*/

return [
    'currency' => env('REVENUE_SHARE_CURRENCY', 'XAF'),

    'residual' => 'fecapme',

    'beneficiaries' => [
        'fecapme' => ['name' => 'FECAPME', 'payable_account' => null],
        'opesware' => ['name' => 'Opesware Technologies', 'payable_account' => 'opesware_payable'],
    ],

    // purpose => [beneficiary => percent]; the residual beneficiary gets the rest.
    'initial_rules' => [
        'registration' => ['opesware' => 72],
        'dues' => ['opesware' => 72],
        'plan_subscription' => ['opesware' => 72],
        'certificate_printing' => ['opesware' => 100],
        'card_printing' => ['opesware' => 100],
        'project_contribution' => ['opesware' => 0],
        'donation' => ['opesware' => 0],
    ],

    'purpose_labels' => [
        'registration' => 'Frais d\'inscription',
        'dues' => 'Cotisation (adhésion)',
        'plan_subscription' => 'Abonnement formule',
        'certificate_printing' => 'Impression certificat',
        'card_printing' => 'Impression carte',
        'project_contribution' => 'Contribution projet',
        'donation' => 'Don',
    ],

    // Post the split to the accounting ledger (Accounting context, erp-10).
    'post_to_ledger' => (bool) env('REVENUE_SHARE_POST_TO_LEDGER', true),

    /*
    | This context's ledger accounts per chart (code, name), seeded by the
    | revenue-share migration and posted as raw codes. TO BE CONFIRMED BY
    | THE ACCOUNTANT. opesware_payable: liability to the operator (class 4);
    | operator_revenue_share: contra-revenue (class 7, debit balance) so that
    | FECAPME's income statement shows only FECAPME's share.
    */
    'accounts' => [
        'syscohada' => [
            'opesware_payable' => ['4012', 'Fournisseurs - Opesware Technologies (quote-part plateforme)'],
            'operator_revenue_share' => ['7091', 'Quote-part des produits reversée à l\'opérateur (Opesware)'],
        ],
        'sycebnl' => [
            'opesware_payable' => ['4012', 'Fournisseurs - Opesware Technologies (quote-part plateforme)'],
            'operator_revenue_share' => ['7091', 'Quote-part des produits reversée à l\'opérateur (Opesware)'],
        ],
    ],

    // Settlement method => [logical account credited, journal].
    'settlement_methods' => [
        'bank' => ['account' => 'bank', 'journal' => 'BQ'],
        'mtn' => ['account' => 'mtn_clearing', 'journal' => 'MTN'],
        'orange' => ['account' => 'orange_clearing', 'journal' => 'OM'],
        'cash' => ['account' => 'cash', 'journal' => 'CA'],
    ],

    'attachments_disk' => env('REVENUE_SHARE_ATTACHMENTS_DISK', 'local'),
];
