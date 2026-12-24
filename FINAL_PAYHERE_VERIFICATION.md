# Final PayHere Verification - SPPOS

Date: 2026-12-23

## 1. Configuration

- Provider: payhere.
- Environment: sandbox.
- Checkout URL: https://sandbox.payhere.lk/pay/checkout.
- Currency: USD.
- Merchant ID length: 7.
- Merchant secret: decrypts successfully.
- Credentials stored encrypted in platform_settings.
- No PayHere values in .env.

## 2. Signature Verification

Formula:
md5(merchant_id + order_id + amount + currency + status_code + strtoupper(md5(secret)))

- Implemented in PlatformPaymentService::verifyPayHereSignature.
- Uses hash_equals for comparison.
- Returns false if credentials missing.

## 3. Notify Endpoint

- Route: POST /payments/payhere/notify.
- CSRF excluded.
- Validates required fields.
- Verifies signature.
- Verifies merchant ID.
- Looks up SubscriptionPayment by invoice_number.
- Calculates expected amount including tax using BCMath scale 6 then number_format to 2 decimals.
- Compares amount and currency case-insensitively.
- Uses lockForUpdate inside DB transaction for duplicate handling.
- Duplicate paid notification returns OK without reprocessing.
- Failed status codes -1, -2, -3 mark payment failed.
- Activation only happens on status_code 2.
- Activates pending subscription and cancels prior active/trial subscriptions.

## 4. Browser Return

- SubscriptionController::callback only activates if payment status is already STATUS_PAID.
- Browser return cannot set payment status.
- This is safe.

## 5. Amount Consistency

- Checkout total: base + tax (scale 6).
- Notify expected amount: same formula.
- Previous mismatch 20.61 vs 20.62 fixed.

## 6. Not Completed

- Real sandbox transaction not completed.
- Reason: notify URL is not publicly reachable from local environment.
- Renewal, expiry, downgrade, cancellation workflows are not implemented/tested.
- Concurrent duplicate notification test not performed manually (automated smoke test covers invalid signature only).

## 7. Manual Testing Required

1. Deploy to staging with HTTPS URL.
2. Set APP_URL to staging URL.
3. Select a paid plan.
4. Complete PayHere sandbox checkout.
5. Confirm notify reaches staging URL.
6. Confirm subscription becomes active.
7. Test cancel and failed payment paths.

## 8. Classification

PayHere sandbox integration is configured and automated tests pass. It is not marked fully verified until a real sandbox transaction and notification are completed.
