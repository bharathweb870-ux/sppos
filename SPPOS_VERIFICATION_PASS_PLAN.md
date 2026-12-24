# Practical Verification Pass Plan (Business POS Types)

## Scope
- Verify the 15 POS templates and their representative business types.
- Do not claim all 45 business types are browser-tested.
- Do not change cart business logic. UI and layout changes are allowed.
- Do not delete or alter production data. Use temporary test data and clean it up.

## Assumptions
- The 45-type requirements table is still not available. Compare against seeded templates and code defaults.
- Demo accounts: owner@demo.test, cashier@demo.test, restaurant.owner@test.local, support@demo.test (password Password123!).
- Live DB: saas_pos (MySQL). Tests use SQLite :memory:.

## Template Groups (15)
Group by layout_key. Test one representative business per group.

| # | Template (layout_key) | Representative business type | Key checks |
|---|---|---|---|
| 1 | restaurant_grid | Restaurant | KOT, table, modifiers, cart UI |
| 2 | quick_drinks | Cafe / Drinks | Fast entry, modifiers |
| 3 | quick_order | Fast food counter | Quick checkout |
| 4 | production_orders | Bakery / Manufacturing | Batch/expiry deduction |
| 5 | events_orders | Events / Catering | Packages, order note |
| 6 | variant_grid | Clothing / Apparel | Variant picker required |
| 7 | barcode_grid | Grocery / Retail | Barcode scan, search |
| 8 | serial_grid / item_serial | Mobile / Computer shop | Serial/IMEI picker |
| 9 | unit_grid | Unit conversion retail | Quantity in product unit |
| 10 | bulk_grid | Wholesale | Bulk qty, customer account |
| 11 | service_jobs | Repair / Service | Service job note, material deduction |
| 12 | rental_assets | Rental | Rental period note, asset |
| 13 | standard_grid | General retail | Default flow |
| 14 | (fallback) | Any | Safe fallback template |
| 15 | (non-stock) | Service-only | Non-stock add, no stock check |

## Verification Steps

### A. Automated (PHPUnit)
For each template group, add or reuse a feature test that:
1. Logs in as a user with access to a business of that type.
2. Opens GET /pos and asserts 200.
3. Adds one product to cart via POST /pos/cart/add and asserts redirect/200.
4. Opens GET /pos/payment (if allowed) and asserts 200 or correct gate.
5. Clears cart after test.

Run: `php artisan test --filter=Pos` (or targeted test class).

### B. Browser Spot Checks (3-5 templates)
Pick 3-5 templates with demo data (Restaurant already done). For each:
1. Desktop 1280x900: POS fills viewport; product grid and cart visible; cart items visible; totals reachable.
2. Tablet 768x1024: same checks; no overlap.
3. Mobile 390x844: product list scrolls; bottom cart bar visible; cart bottom sheet opens and shows items; totals reachable.
4. Add 1 item and 5 items (create temporary products, then delete).
5. Capture screenshots to public/screenshots/pos-<template>-<size>.png.

### C. Data Rules
- Create temporary products with a clear prefix (e.g. "VERIFY TMP").
- Delete them after the check.
- Do not change seeded demo data or business settings.

### D. Reporting
- Update SPPOS_BROWSER_TEST_REPORT.md with:
  - Date, template, business, viewport, result (pass/fail), notes.
  - List of screenshots.
  - Explicit statement of which types were NOT tested.

## Exit Criteria
- All 15 templates have at least one automated POS smoke test passing.
- At least 5 templates have browser spot checks at 3 viewports.
- No cart business logic changed.
- `php artisan test` passes.
- `npm run build` passes.
- Temporary data cleaned up.
