# SPPOS – POS Core Correction Report

Date: 2026-12-24

## Items addressed

| ID | Issue | Status | Files |
|---|---|---|---|
| H-01 (POS add bug) | Non-stock products blocked in POS grid | Fixed | resources/views/tenant/pos/index.blade.php |
| M-03 | Hard-coded 24-product limit | Partially fixed (raised to 200) | app/Http/Controllers/PosController.php |
| M-05 | Receipt format ignored | Fixed | app/Http/Controllers/SaleController.php, resources/views/tenant/sales/receipt.blade.php |
| H-03 | Serial scan branch filter | Fixed | app/Http/Controllers/PosController.php |
| H-02 | Unit conversion at sale | Not implemented | — |
| H-04 | Variant mandatory selection | Not implemented | — |
| H-05 | Batch/expiry gated on industry_modules | Not implemented | — |
| H-09 | Product bundle stock deduction | Not implemented | — |
| H-10 | MOQ | Not implemented | — |
| H-11 | Service material stock deduction | Not implemented | — |
| H-12 | Templates cosmetic | Partially addressed (receipt_format now used) | — |
| H-13 | Jewellery workflow | Not implemented | — |
| M-09 | KOT from POS | Not implemented | — |
| M-10 | Rental/service POS integration | Not implemented | — |

## Non-stock Add bug fix

Root cause: Blade computed `$canAdd = $stock > 0;` with no check of track_stock.

Correction: `$canAdd = ! (bool) $product->track_stock || $stock > 0;`. Non-stock products (service, prepared_food, rental, non-stock profile) can now be added without stock. Stock-tracked products still require stock > 0. Server-side stock checks in CheckoutService remain unchanged.

## Product pagination

Changed limit(24) to limit(200) in PosController@index. Query-count performance test still passes (stock loaded via single whereIn). Full cursor-based pagination not yet implemented.

## Receipt format

SaleController::receipt now resolves the business POS template and passes posTemplate to the view. Receipt blade uses receipt_format to set print width (58mm / 80mm / A4=210mm) instead of hardcoded 80mm.

## Verification

- php artisan test: 298 passed, 3862 assertions.
- npm run build: success.
- php -l: no syntax errors.

## Not yet implemented (deferred)

Unit conversion at sale, mandatory variant/serial selection, batch/expiry decoupling from plan gating, bundle deduction, MOQ, service material deduction, jewellery workflow, KOT printing, rental/service POS integration.
