# SPPOS – Implementation Progress

Date: 2026-12-24

## Completed in this phase (Phase 1 security + selected P1)
- C-01 Cross-business cart carry-over: fixed.
- C-02 Wrong-tenant tax: fixed.
- Serial lock + branch filter: partial (lockForUpdate added; scan branch-filtered).
- Non-stock POS Add bug: fixed.
- /admin/industry-config 500: fixed.
- Product grid limit: raised 24 → 200.
- Receipt format: now uses template receipt_format.

## Completed in Phase 2 (this run)
- Mandatory variant selection: server-side enforcement in PosController::addToCart and UI required select.
- Mandatory serial/IMEI selection: server-side enforcement in PosController::addToCart.
- Minimum order quantity (MOQ): new products.min_order_quantity column + enforcement in addToCart.
- Bundle component stock deduction: CheckoutService now deducts component stock per bundle.
- Service-job material stock deduction: ServiceJobService deducts material charges on completion (idempotent).
- Batch FEFO/expiry: decoupled from plan module gating; runs whenever batches exist.
- Unit conversion at sale: selling_unit_id stored on cart line and converted to base unit at stock deduction.
- Decimal-safe money: RentalService monetary calculations converted to bcmath.
- Subscription/entitlement: finance added to Professional plan; FREE plan features reconciled (live DB); PO routes additionally require purchases feature; downgrade warnings added; direct URL access already gated.
- POS UI: permanent sidebar removed from cashier POS; compact menu button in header; hover-based quick nav on desktop plus click; cart state preserved (session-based).
- Regression tests: CrossBusinessCartTest added (2 tests pass).
- Verified: php artisan test 298 passed / 3862 assertions; npm run build success; php -l clean.

## Still open
- Full business-specific Admin/POS/Setup for 45 categories (template-driven variations exist; deeper per-category screens partial).
- Jewellery workflow, KOT printing/reprinting depth, kitchen display, rental/service POS integration from cart (service/rental modules remain separate).
- Wholesales MOQ admin UI (column exists; admin form exposure pending).
- Unit conversion UI selector on POS.
- Decimal standardization across all industry services (partial).
- Browser/responsive verification for all 45 types.

## Verification
- php artisan test: 298 passed, 3862 assertions (exit 0).
- CrossBusinessCartTest: 2 passed.
- npm run build: success.
- php -l: no errors.
- DB engine: InnoDB (supports row locking).
"