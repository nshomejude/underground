<?php

declare(strict_types=1);

use Infrastructure\Payments\FakeGateway;

/*
|--------------------------------------------------------------------------
| Payments (mobile money)
|--------------------------------------------------------------------------
| The Payments core picks a gateway per channel, then signs a per-intent callback
| URL. Provider adapters (MTN MoMo, Orange Money) own the `mtn_momo` and
| `orange_money` keys and bind `payments.gateway.<key>` in the container.
*/

return [

    // Gateway (provider key) used when a channel has no explicit gateway below.
    'default' => env('PAYMENTS_GATEWAY', 'fake'),

    // channel => provider key. null = the default gateway.
    'channels' => [
        'mtn_momo' => env('PAYMENTS_MTN_GATEWAY'),
        'orange_money' => env('PAYMENTS_ORANGE_GATEWAY'),
    ],

    // provider key => PaymentGateway class, used only when no 'payments.gateway.<key>' container binding exists.
    'drivers' => [
        'fake' => FakeGateway::class,
    ],

    // Cameroon national-number prefixes (9 digits, 6XXXXXXXX) per channel; the longest match wins.
    // Operators receive new blocks over time: keep this list current.
    'msisdn_prefixes' => [
        'mtn_momo' => ['650', '651', '652', '653', '654', '67', '680', '681', '682', '683', '684'],
        'orange_money' => ['640', '655', '656', '657', '658', '659', '69', '685', '686', '687', '688', '689'],
    ],

    // Minutes a payer has to approve before the intent expires.
    'intent_ttl_minutes' => (int) env('PAYMENTS_INTENT_TTL', 30),

    // Open intents older than this are re-queried by payments:reconcile.
    'reconcile_after_minutes' => (int) env('PAYMENTS_RECONCILE_AFTER', 10),

    // Signs callback URLs and keys the MSISDN hash. Falls back to a key derived from APP_KEY.
    'callback_secret' => env('PAYMENTS_CALLBACK_SECRET'),

    // Requests per minute per IP on /webhooks/payments/*.
    'webhook_rate_limit' => (int) env('PAYMENTS_WEBHOOK_RATE_LIMIT', 120),

    // Purposes a member may start through POST /api/v1/payments. Dues, plans and project
    // contributions start from their own contexts, which validate the payable first.
    'api_purposes' => ['donation'],

    // Disk for manual-payment evidence (private).
    'attachments_disk' => env('PAYMENTS_ATTACHMENTS_DISK', 'local'),
];
