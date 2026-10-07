# Orange Money Cameroon adapter

`OrangeMoneyGateway` implements the frozen `Domain\Payments\Gateway\PaymentGateway` port against the
**Orange Money Web Payment** API (Orange Developer). Every endpoint is config-driven
(`config/payments.php` → `orange_money`), because the Cameroon variant depends on the contract
Orange Cameroon signs.

## Flow implemented (web payment / redirect)

1. `POST token_url` (Basic `client_id:client_secret`, `grant_type=client_credentials`) → bearer token, cached with TTL `expires_in - 60`, dropped and refreshed once on a 401.
2. `POST webpayment_path` with `merchant_key, currency, order_id (= intent ULID), amount, return_url, cancel_url, notif_url, lang, reference` → `pay_token, payment_url, notif_token`. The payer is redirected to `payment_url`; `notif_token` is returned as `InitiationResult::notificationSecret`.
3. Orange POSTs `{status, notif_token, txnid}` to `notif_url`. `verifyNotification()` compares `notif_token` with the stored secret using `hash_equals`. The claim is only a hint.
4. `POST status_path` with `order_id, amount, pay_token` → `{status, txnid}` is the authoritative status.

The provider reference is `order_id|amount|pay_token` so `fetchStatus()` is self-contained.
Orange rejects a reused `order_id`, so a retried `initiate()` for the same intent is served from the cache (`initiation_ttl`).

## Alternative: merchant payment (push, "MP") API

Orange Cameroon often grants merchants the **merchant-payment push API** instead: an `X-AUTH-TOKEN`
header plus OAuth bearer, `POST .../mp/init` to obtain a `payToken`, then `POST .../mp/pay` with
`subscriberMsisdn`, `channelUserMsisdn` (merchant number), `amount`, `orderId`, `pin` (merchant PIN)
and `notifUrl`; the payer confirms on the phone (USSD) and status comes from `GET .../mp/paymentstatus/{payToken}`.
If that is the contract signed, implement it in this namespace behind the same port: `redirectUrl` becomes
null, `providerReference` the `payToken`, and the notification is verified by its echoed token/IP. The PIN
and `X-AUTH-TOKEN` must be added to `Redactor` (already covered: `pin`, `x-auth-token`).

## To confirm with Orange Cameroon before go-live

- Base URL, paths and API version for CM; whether the dev currency is `OUV` (`ORANGE_MONEY_WIRE_CURRENCY`).
- Amount format (integer XAF assumed), `order_id`/`reference` length limits.
- Status vocabulary (`INITIATED, PENDING, SUCCESS, FAILED, EXPIRED` assumed) and whether the status body echoes the amount.
- Notification format (JSON vs form) and source IPs.
