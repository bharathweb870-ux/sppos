# SPPOS PayHere Setup Guide

## Platform Admin

1. Set payment provider to payhere.
2. Set environment: sandbox or live.
3. Enter Merchant ID (API key) and Merchant Secret (secret). Stored encrypted.
4. Optional: App ID and App Secret for card charging.

## Callback

- Notify URL must be reachable by PayHere: /payhere/notify (CSRF excluded).
- Server notification is authoritative; browser redirect does not activate subscription.
- Amount comparison includes tax based on business tax rate.

## Testing

- Use sandbox credentials only. Do not charge real money.
- Test successful, failed, duplicate notification, bad signature, bad amount, bad currency.