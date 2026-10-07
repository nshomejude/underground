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
    // Days to keep webhook deliveries that failed authentication (one per intent and hour).
    'invalid_receipt_retention_days' => (int) env('PAYMENTS_INVALID_RECEIPT_RETENTION_DAYS', 30),
    // Payables settled by exactly one payment: at most one open intent each (a repeat returns it),
    // and a second success is a duplicate (suspense + refund, never revenue). M1.
    // Keep in sync with the 2026_10_11_000003 partial unique index.
    'single_settlement_payables' => ['dues_invoice', 'registration_invoice', 'plan_subscription', 'print_request'],
    // USSD prompts to one phone number (all payers, purposes and IPs), M2.
    'msisdn_limits' => [
        'per_10_minutes' => (int) env('PAYMENTS_MSISDN_PER_10_MINUTES', 3),
        'per_day' => (int) env('PAYMENTS_MSISDN_PER_DAY', 10),
    ],

    // Purposes a member may start through POST /api/v1/payments. Dues, plans and project
    // contributions start from their own contexts, which validate the payable first.
    'api_purposes' => ['donation'],

    // Disk for manual-payment evidence (private).
    'attachments_disk' => env('PAYMENTS_ATTACHMENTS_DISK', 'local'),

    /*
    |==========================================================================
    | BEGIN provider adapters (ERP agent 2): mtn_momo + orange_money
    |==========================================================================
    | Every endpoint/field below follows the providers' PUBLISHED docs and MUST
    | be confirmed against the signed MTN Cameroon / Orange Cameroon contracts
    | before go-live (see src/Infrastructure/Payments/OrangeMoney/README.md).
    */

    'mtn_momo' => [
        // Sandbox: https://sandbox.momodeveloper.mtn.com ; production base URL is
        // issued by MTN with the production keys (ASSUMPTION: https://proxy.momoapi.mtn.com).
        'base_url' => env('MTN_MOMO_BASE_URL', 'https://sandbox.momodeveloper.mtn.com'),
        // "sandbox" or "mtncameroon" (production).
        'target_environment' => env('MTN_MOMO_TARGET_ENVIRONMENT', 'sandbox'),
        // Collections product subscription key (Ocp-Apim-Subscription-Key).
        'subscription_key' => env('MTN_MOMO_SUBSCRIPTION_KEY'),
        'api_user' => env('MTN_MOMO_API_USER'),
        'api_key' => env('MTN_MOMO_API_KEY'),
        // Host given to the sandbox provisioning call (payments:mtn-sandbox-provision).
        'callback_host' => env('MTN_MOMO_CALLBACK_HOST', 'localhost'),
        // Source IPs/CIDRs allowed to call our callback. MTN publishes them per
        // market on request (ASSUMPTION: list supplied by MTN Cameroon). Empty list:
        // every callback is rejected, unless a non-production environment opts in below.
        'callback_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('MTN_MOMO_CALLBACK_IPS', ''))))),
        // Non-production only: accept callbacks from any IP while the allowlist is empty.
        // Ignored in production. Callbacks are always re-queried before crediting.
        'allow_empty_callback_ips' => (bool) env('MTN_MOMO_ALLOW_EMPTY_CALLBACK_IPS', false),
        // Decimal places per currency on the wire (MTN sends decimal strings).
        'currency_decimals' => ['XAF' => 0, 'EUR' => 2],
        'timeout' => (int) env('MTN_MOMO_TIMEOUT', 20),
        'connect_timeout' => (int) env('MTN_MOMO_CONNECT_TIMEOUT', 5),
        'retries' => (int) env('MTN_MOMO_RETRIES', 2),
        'retry_sleep_ms' => (int) env('MTN_MOMO_RETRY_SLEEP_MS', 200),
        // Seconds subtracted from expires_in when caching the bearer token.
        'token_ttl_margin' => 60,
        'cache_store' => env('PAYMENTS_TOKEN_CACHE_STORE'),
        'log_channel' => env('PAYMENTS_LOG_CHANNEL'),
    ],

    'orange_money' => [
        // Orange Developer "Orange Money Web Payment" (ASSUMPTION: CM endpoint
        // variant; Orange CM may instead issue the merchant-payment push API, see README).
        'base_url' => env('ORANGE_MONEY_BASE_URL', 'https://api.orange.com'),
        'token_url' => env('ORANGE_MONEY_TOKEN_URL', 'https://api.orange.com/oauth/v3/token'),
        'webpayment_path' => env('ORANGE_MONEY_WEBPAYMENT_PATH', '/orange-money-webpay/cm/v1/webpayment'),
        'status_path' => env('ORANGE_MONEY_STATUS_PATH', '/orange-money-webpay/cm/v1/transactionstatus'),
        'client_id' => env('ORANGE_MONEY_CLIENT_ID'),
        'client_secret' => env('ORANGE_MONEY_CLIENT_SECRET'),
        'merchant_key' => env('ORANGE_MONEY_MERCHANT_KEY'),
        // Orange's dev environment uses the test currency "OUV"; production "XAF".
        // When set, overrides the intent currency on the wire.
        'wire_currency' => env('ORANGE_MONEY_WIRE_CURRENCY'),
        'lang' => env('ORANGE_MONEY_LANG', 'fr'),
        // Where the payer lands when they cancel on the Orange page (defaults to return_url).
        'cancel_url' => env('ORANGE_MONEY_CANCEL_URL'),
        'timeout' => (int) env('ORANGE_MONEY_TIMEOUT', 20),
        'connect_timeout' => (int) env('ORANGE_MONEY_CONNECT_TIMEOUT', 5),
        'retries' => (int) env('ORANGE_MONEY_RETRIES', 2),
        'retry_sleep_ms' => (int) env('ORANGE_MONEY_RETRY_SLEEP_MS', 200),
        'token_ttl_margin' => 60,
        // How long a web-payment initiation is remembered for idempotent retries (seconds).
        'initiation_ttl' => (int) env('ORANGE_MONEY_INITIATION_TTL', 86400),
        'cache_store' => env('PAYMENTS_TOKEN_CACHE_STORE'),
        'log_channel' => env('PAYMENTS_LOG_CHANNEL'),
    ],

    /*
    |==========================================================================
    | END provider adapters (ERP agent 2)
    |==========================================================================
    */

];
