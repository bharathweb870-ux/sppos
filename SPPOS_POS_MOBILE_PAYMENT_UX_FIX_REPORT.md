# SPPOS POS – Compact Product Cards, Mobile UX, Fast Payment and Cart Quantity Fix Report

Date: 2026-12-25
Scope: shared POS views used by all 45 business types (`tenant/pos/index`, `tenant/pos/payment`, `layouts/pos`, `css/app.css`). No routes, endpoints, permissions, validation or data structures were changed.

## 1. Product card size changes

| Item | Before | After |
| --- | --- | --- |
| Desktop card width | stretched to template grid (140–300px) | 155–185px (measured 156px at 1365px) |
| Image height | 144px / 160px | 100px mobile, 108px desktop |
| Card padding | 12px | 8px mobile, 10px desktop |
| Product name | 14px | 13.5px, 2-line clamp |
| Price | 12px badge on image | 13px in card body |
| Add button height | 44px | 32px (`kd-compact-btn`) |

Other card details:
- One shared compact card grid for all templates: `grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5 min-[1750px]:grid-cols-6`.
- Image uses `object-cover`; products without an image show a clean placeholder icon, not initials.
- Cards in each row stretch to equal height; the Add button sits at the bottom (`mt-auto`).
- Business-specific fields stay in the card: unit/SKU/stock/service tag, variant select, serial select and modifier chips (shown only when the product/template has them).
- A single product keeps the card width and is not stretched.

## 2. Desktop grid results

Measured in Chromium at **1365 × 900** (Test Restaurant, 13 products: 1 real + 12 temporary test products):
- Grid: **4 columns**, each **156px** wide.
- Image: **154 × 108px**.
- First-row card heights: **249px** for all 4 cards.
- Long product name clamped to 2 lines (37px heading), same card height.
- Temporary image product loaded through the product image route (`200`, `image/png`) and showed in the card.
- No horizontal overflow (`scrollWidth = clientWidth = 1365`).
- With only 1 product, the card stays 160px wide.

## 3. Mobile scrolling improvements

- Template bar is compact (42px) and hides the inventory badge and workflow hint on small screens.
- Search area reduced to 94px on mobile: 40px barcode row, 40px search row, compact 28px category pills; category dropdown hidden on mobile (pills replace it).
- Product grid starts immediately below the category pills.
- Mobile cart bar is fixed at the bottom with item count, total and Pay; safe-area padding added.
- Bottom padding added to `main` and to the POS page so the bottom bar does not cover Add buttons.
- Cart bottom sheet sits above its backdrop (`z-index`: sheet 70, backdrop 65). Body scroll is locked only while the sheet is open.
- Checked at **390 × 844**: Add button bottom 543px, bottom bar top 779px → visible without scrolling.
- Checked at **308 × 640**: Add button bottom 561px, bottom bar top 575px → visible without scrolling; no horizontal overflow (`scrollWidth 293 = clientWidth 293`).
- Cart line on mobile now wraps to two rows (name/remove, then quantity/discount) and fits at 308px.

## 4. Quantity button root cause

On mobile, the cart is a bottom sheet. `openCart()` adds the class `.is-open` to `#pos-cart` at runtime, and CSS hides the sheet when it does not have that class (`#pos-cart:not(.is-open) { display: none !important; }`).

After tapping `+`, `refreshCart()` fetched the POS page and replaced `#pos-cart` with a fresh copy. The fresh copy from the server does **not** have `.is-open`, so the sheet disappeared. The backdrop (`#pos-cart-backdrop`, dark fixed overlay) was not hidden, so it stayed over the whole screen. The cashier saw a dark, stuck screen.

Related issues also fixed:
- Two quantity taps in quick succession could send overlapping requests and overwrite each other.
- A failed update left the optimistic quantity on screen without restoring server state.

## 5. Quantity bug fix

- `refreshCart()` keeps `.is-open` on the new cart before replacing the old one and re-syncs the backdrop and body class. If the sheet was closed, it calls `closeCart()`.
- Cart scroll position is kept after refresh.
- Mobile bar is replaced by id (`#pos-mobile-bar`), not by a broad class selector.
- Cart requests run one at a time in tap order (`queueCartTask`). Rapid `+` taps update the quantity input immediately and coalesce into one update request with the final quantity.
- `-`, Remove, discount and customer changes use the same queue.
- A rejected request shows the server error toast and reloads the cart from the server, restoring the correct quantity.
- Quantity is clamped at 0 (no negative); the server still removes a line at 0 and still validates stock and pricing.
- No page reload, no modal opens, no backdrop appears on quantity changes.

Verified:
- Desktop (1365px): 4 rapid `+` taps → quantity 5, one `POST /pos/cart/update`; another `+` → 6; two `-` → 4. Line total, cart total and subtotal updated each time. No modal or backdrop.
- Mobile (390px, cart sheet open): 3 rapid `+` taps → quantity 5, sheet still open (`is-open`, `z-index 70` above backdrop `65`), body locked correctly. Another `+` → 6. 5 rapid `-` taps → 1, total 10.00. Close button hid the sheet and backdrop.

## 6. Payment amount auto-fill removal

- Default payment row now starts with an **empty** amount (`old('payments', [['method' => 'cash', 'amount' => '']])`).
- Selecting a payment method card never fills the amount and never changes the amount.
- Amount input is larger (`min-h-48px`, 16px bold, `inputmode=decimal`), full width on mobile, placeholder "Amount received".
- The order total is shown separately as **Total payable** in the payment panel and in the order summary.
- Split payment rows start empty.
- Quick amount buttons (Exact cash, 100, 500, 1000) only fill an existing cash row when the cashier clicks them; they never change the method.

Verified on fresh payment page: amount `""`, method `cash`, total payable shown (48.00 desktop, 60.00 mobile, 10.00 checkout test).

## 7. Payment method behavior

- Change is calculated from cash only.
- Non-cash methods (card, bank transfer, digital) cannot exceed the amount still due. If the cashier switches method and the existing amount is too high, the amount is cleared. If the amount is still valid, it is kept.
- Server-side validation is unchanged and remains authoritative (`payments.*.amount`, non-cash overpayment, cash register session, card token).

Verified:
- Total 48.00, select Cash → amount empty.
- Type 1000 in Cash → total received 1000.00, remaining 0.00, change 952.00.
- Switch to Card with 1000 entered → amount cleared, change 0.
- Type 30, switch to Bank transfer (≤ 48) → amount kept, change 0.00.
- Type 60 on Bank transfer (> 48) → change stayed 0.00, amount cleared on change.
- Total 60.00, enter 1500 Cash → change 1440.00; enter 100 Cash → change 40.00.
- Add split payment row → second row amount empty.

## 8. Browser test results

Browser: local Chromium preview, server `http://127.0.0.1:8000`.

Desktop, 1365 × 900, restaurant owner (`restaurant.owner@test.local`, Test Restaurant):
- POS compact grid, 4 columns, images and placeholder, long names, 13 products and 1 product.
- Add product through the order type popup (Takeaway) by AJAX: cart updated, toast shown, cart pill shows Takeaway.
- Rapid quantity changes, decrease and KOT test:
  - Send to Kitchen created **KOT-000005**; Print KOT link appeared.
  - Second click returned the same KOT and created no new order or ticket.
- Payment page: empty received amount, method selection, change calculation, split row, fixed Complete Sale only on mobile.
- Checkout attempts on Test Restaurant:
  - Cash was blocked by the server with "Open a cash register session before you take cash payments." (register is closed for this test account).
  - Card was blocked by the server with "Card payment token is required." (platform payment is configured).
  - These are existing server validation rules and were not bypassed.

Mobile checkout, 390 × 844 (Demo Mart, owner@demo.test, open register):
- Cash checkout was blocked by the existing register-session rule (open session belongs to a different user).
- Card checkout required a payment token.
- Completed a test checkout with Bank transfer 10.00 → redirected to receipt **INV-000002** (`/sales/7/receipt?print=1`). This test sale remains in local Demo Mart data.

Important tool limitation: in this preview environment, real mouse clicks and typed keys on page buttons did not fire page handlers reliably (login button, dashboard buttons). Tests were run in the real Chromium page with in-page JS clicks, input events and form submit, and verified by DOM state, network logs and screenshots. The physical mouse/touch path should be confirmed by the user.

## 9. Screen sizes tested

- Desktop: **1365 × 900**
- Mobile: **390 × 844**
- Small mobile: **308 × 640**

## 10. Business types visually verified

- **Retail store** — Demo Mart, "Barcode Retail POS" template: mobile POS, cart sheet, quantity, payment page (390 and 308 widths).
- **Restaurant** — Test Restaurant, "Restaurant POS" template: desktop POS, order type popup, quantity, KOT/Print KOT, payment page (1365), mobile POS layout (390).

Not visually verified (no local test accounts or data):
- **Grocery**, **Clothing**, **Mobile shop** — there are no businesses of these types in the local database (only 4 businesses: 1 retail, 3 restaurant).
- **Variants and serial selection** — 0 variants and 0 serials exist in the local database. Shared card markup and existing automated tests still cover these flows.
- Product with uploaded image was verified with a temporary product and temporary image; both were removed after testing. 12 temporary products used for the many-products/long-name test were also removed.
- Business 4 (`bharathreegan3@gmail.com`) still cannot sign in on the local server (existing issue).

## 11. Automated test results

- `php -l` on `index.blade.php`, `payment.blade.php`, `layouts/pos.blade.php`: no syntax errors.
- `php artisan view:cache`: OK.
- `npm run build`: OK (`app-C6FDH48E.css` 109.24 kB, `app-B938uGId.js` 282.18 kB).
- `php artisan test --compact`: **300 passed (3868 assertions)**.
- Browser console: no JavaScript errors on POS or payment pages; one earlier image 404 was from the temporary image before the file was placed in the right disk, then loaded `200 image/png`.

## 12. Remaining issues

- Real mouse/touch events could not be fully verified in the preview pane (see tool limitation above).
- No local test data for Grocery, Clothing, Mobile shop, variants or serials; those templates use the same shared compact card markup but were not opened in a browser.
- Cash checkout on Test Restaurant is blocked by its closed register session; card checkout needs a platform payment token. Both are existing server rules.
- Only POS views, POS layout and `app.css` were changed. The Admin dashboard and other admin pages still use the earlier light shell design from the previous task.
- Mobile POS page scrolls as a single window scroll (no nested scroll conflict), while the cart bottom sheet has its own scroll area.
- This working tree also includes the earlier uncommitted POS redesign and dashboard changes. Nothing was committed or pushed.
