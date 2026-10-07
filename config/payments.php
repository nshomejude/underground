<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payments core (agent 1) keys go ABOVE this block.
    |--------------------------------------------------------------------------
    */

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
        // check skipped outside production, every callback rejected in production.
        'callback_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('MTN_MOMO_CALLBACK_IPS', ''))))),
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
