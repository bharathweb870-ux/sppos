# SPPOS – Critical Security Fix Report

Date: 2026-12-24
Scope: Priority 0 critical security corrections (C-01, C-02, serial race) plus ownership checks.

## Summary

| ID | Issue | Status | Files changed |
|---|---|---|---|
| C-01 | Cross-business cart carry-over | Fixed (server-side) | BusinessSwitchController.php, CartService.php, CheckoutService.php |
| C-02 | Wrong-tenant tax setting | Fixed | CartService.php |
| H-03a | Serial double-sale race (lock) | Partially fixed | CheckoutService.php, PosController.php |
| H-03b | Serial scan branch filter | Fixed | PosController.php |

## C-01: Cross-business cart carry-over

Root cause: BusinessSwitchController did not clear pos_cart; CartService::computed() loaded products/variants with withoutGlobalScope('business'); CheckoutService did not verify product ownership.

Correction implemented:
- BusinessSwitchController::switch now forgets pos_cart and pos_branch_id on business switch.
- CartService stores business_id in the cart; cart() resets the cart when the stored business_id differs from the current business (defense against stale session).
- CartService::computed() now scopes Product and ProductVariant queries by current business_id (falls back to unscoped only when no business context, e.g. legacy tests).
- CheckoutService::checkout transaction now verifies each line's product belongs to the current business before creating SaleItems; throws ValidationException otherwise.

Tests added: none new in this phase; existing 298 tests pass. Regression coverage recommended: add multi-business cart carry-over test (see SPPOS_IMPLEMENTATION_PROGRESS.md).

## C-02: Wrong-tenant tax setting

Root cause: BusinessSetting::first() without business filter.

Correction implemented:
- CartService::computed() now queries BusinessSetting scoped by business_id when a business context exists.

## Serial race and branch filter

Correction implemented:
- CheckoutService serial marking now uses lockForUpdate() on the ProductSerial row.
- PosController::scan serial lookup now filters by branch_id (resolved branch).

Remaining: mandatory serial selection for serial-mode products is not yet enforced server-side (requires a product flag; tracked as H-03b open).

## Verification

- php artisan test: 298 passed, 3862 assertions, exit 0.
- php -l on all changed files: no syntax errors.
- npm run build: success.

## Limitations

- No new automated regression tests added for cross-business cart carry-over yet; existing suite does not cover it.
- Serial concurrency test not added; lockForUpdate is in place.
