# Phase 5B PayHere Sandbox Verification Report

Date: December 23, 2026

## 1. Scope

This report covers the PayHere sandbox subscription payment flow in the existing SPPOS Laravel application. No payment integration was rebuilt. Changes were additive: one rounding consistency fix in `PayHereController` and `SubscriptionController`, plus a new automated test suite.

## 2. Configuration Audit

Verified against the running application (secrets are never printed):

- Payment provider: `payhere`
- Environment: `sandbox`
- Sandbox checkout URL: `https://sandbox.payhere.lk/pay/checkout`
- Sandbox base URL: `https://sandbox.payhere.lk`
- Merchant ID: configured and decrypts successfully (7 characters)
- Merchant secret: configured and decrypts successfully
- App ID / App Secret: configured and decrypt (optional, for card charging)
- Payment environment is stored as a platform setting and can be switched between `sandbox` and `live`; only these two values are accepted
- URL selection is driven by `PlatformPaymentService::environment()`; sandbox and live URLs are distinct
- Return URL: `route('subscription.callback')`
- Cancel URL: `route('subscription.checkout')`
- Notify URL: `route('payments.payhere.notify')` (CSRF excluded, as required for server-to-server calls)
- Currency: `USD`
- Tax: business tax rate applied when `tax_enabled` is true; zero otherwise
- Amount formatting: 2 decimal places via `number_format(..., 2, '.', '')`
- BCMath used in `PayHereController` expected amount and `SubscriptionController::totalAmount`
- Credential getters return `null` on decrypt failure; no plaintext fallback

Result: configuration is consistent with sandbox mode.

## 3. Payment Initiation

Verified through `SubscriptionController::select` and `checkout`:

- New business subscription: trial subscription exists by default; selecting a paid plan creates a `pending` subscription and a `pending` payment
- Trial-to-paid: paid plan selection creates pending subscription; successful notification activates it and cancels the prior trial
- Monthly plan: `ends_at` set to `now()->addMonth()`
- Yearly plan: `ends_at` set to `now()->addYear()`
- Amount and tax: `totalAmount()` adds tax based on business tax rate
- Unique order ID: `PAY-YYYY-NNNNN` format, collision-checked
- Business and subscription association: payment carries `business_id` and `subscription_id`

## 4. PayHere Notification Verification

`PayHereController::notify` verifies, in order:

1. Required fields present (`merchant_id`, `order_id`, `payhere_amount`, `payhere_currency`, `status_code`, `md5sig`)
2. MD5 signature using merchant ID, order ID, amount, currency, status code, and MD5 of merchant secret
3. Merchant ID matches configured value
4. Order ID exists in `subscription_payments`
5. Expected amount (base + tax) matches `payhere_amount`
6. Currency matches
7. Duplicate notification protection: already-paid payments return `OK` without reprocessing
8. Status code handling: `2` activates; `-1`, `-2`, `-3` mark failed; other codes leave pending

Browser return and cancel URLs never activate a subscription. Activation occurs only in `notify` (and the admin payment status endpoint).

## 5. Automated Test Cases

New suite: `tests/Feature/Business/PayHereSubscriptionTest.php` (20 tests). Existing smoke test: `tests/Feature/Business/PayHereNotifySmokeTest.php` (1 test).

| # | Test | Result |
|---|------|--------|
| 1 | Successful payment activates subscription | Pass |
| 2 | Failed payment marks payment failed | Pass |
| 3 | Cancelled payment marks payment failed | Pass |
| 4 | Duplicate notification is idempotent | Pass |
| 5 | Invalid signature rejected (400) | Pass |
| 6 | Incorrect merchant ID rejected (400) | Pass |
| 7 | Incorrect amount rejected (400) | Pass |
| 8 | Incorrect currency rejected (400) | Pass |
| 9 | Unknown order ID rejected (404) | Pass |
| 10 | Repeated notification after success does not change `ends_at` | Pass |
| 11 | Trial-to-paid cancels prior trial | Pass |
| 12 | Monthly plan ends in ~1 month | Pass |
| 13 | Yearly plan ends in ~1 year | Pass |
| 14 | Tax-inclusive amount matches | Pass |
| 15 | Browser callback does not activate without paid payment | Pass |
| 16 | Browser callback does not change state after paid payment | Pass |
| 17 | Pending payment is reused, not duplicated | Pass |
| 18 | Expired subscription is not entitled | Pass |
| 19 | Unique order ID format | Pass |
| 20 | Sandbox environment distinguished | Pass |

## 6. Actual Sandbox Transactions

No live sandbox transaction was completed in this automated pass. The notify URL (`http://127.0.0.1:8000/payments/payhere/notify`) is not publicly reachable from the PayHere sandbox, so PayHere could not deliver a real notification to this environment. The tests above simulate PayHere notifications using the exact signature formula and payload format, including correct merchant ID, amount, currency, and status code.

To complete a real sandbox transaction manually:
1. Expose the app via a public tunnel and set `APP_URL` to that URL.
2. Ensure platform settings use the sandbox merchant credentials.
3. Select a paid plan, submit the PayHere checkout form, and pay with a PayHere sandbox test card.
4. Confirm PayHere calls the notify URL and the subscription becomes active.

## 7. Subscription Status Before and After (Automated)

- Before successful payment: subscription `pending`, payment `pending`
- After successful payment: subscription `active`, payment `paid`, `paid_at` set, `ends_at` set to plan cycle
- After failed/cancelled payment: payment `failed`, subscription remains `pending`
- After duplicate notification: no duplicate payment, subscription remains `active`, `ends_at` unchanged

## 8. Bugs Found and Fixed

1. **Rounding mismatch between checkout and notify.** `PayHereController` computed the expected amount with BCMath at scale 2 (truncation), while `SubscriptionController::totalAmount` used float arithmetic rounded by `number_format`. For tax rates producing a third decimal (e.g., 8.5% on 19.00), the two disagreed (20.61 vs 20.62), which could reject valid payments. Fixed by computing both at scale 6 then formatting to 2 decimals. Files: `app/Http/Controllers/PayHereController.php`, `app/Http/Controllers/SubscriptionController.php`.

No other bugs were found in the notify flow; signature, merchant, amount, currency, status, and duplicate handling behaved as expected.

## 9. Remaining Risks

- Real sandbox transaction not completed; manual verification still required before production readiness.
- Renewal payments are not implemented; only initial activation is handled.
- Expiry is not automated by a scheduler; admin must mark expired.
- Downgrade/cancellation flows are admin-driven; no self-service cancellation endpoint.
- Queue migration for email/SMS is pending; not related to payments.
- Performance and concurrency tests for duplicate notifications under load are not yet covered.

## 10. Verification

- `php artisan test --compact --filter=PayHere`: 21 passed
- `php artisan test --compact`: 277 passed, 3625 assertions
- `php -l` clean on changed files
- `npm run build`: succeeded

Readiness decision: PARTIALLY READY. Automated PayHere notify and subscription lifecycle tests pass, but a real sandbox transaction has not been completed and verified.