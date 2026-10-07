<?php

declare(strict_types=1);

return [
    // Where printed documents are collected when the member does not ask for delivery.
    'pickup_location' => env('FEES_PICKUP_LOCATION', 'FECAPME office, Yaounde'),

    /*
    | Default fee catalogue (client decision), in whole FCFA (XAF has no minor unit).
    | The same registration and membership fee applies to every tier. These seed
    | tier_fees, the current year's dues_schedules and fee_prices; staff can change
    | them afterwards in /admin/fees.
    */
    'defaults' => [
        'registration_fee_minor' => 10_000,   // one-time, on approval
        'membership_fee_minor' => 50_000,     // annual (dues)
        'printing' => [
            'certificate_print_security_paper' => 10_000,
            'certificate_print_framed' => 25_000,
            'card_print' => 5_000,
        ],
    ],
];
