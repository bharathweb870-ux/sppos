# Phase 5B Subscription Report

## PayHere Tax Fix (P5-BUG-001)

- PayHere notify now computes expected amount including tax using business tax rate, matching checkout total.
- Currency, merchant identity, signature, status code verified in PayHereController.
- Duplicate callback processing prevented by status check.
- Server-side notification remains authoritative for activation.

## Remaining

- Renewal/grace/cancellation/reactivation end-to-end verification not performed.
- Downgrade limit enforcement not verified.