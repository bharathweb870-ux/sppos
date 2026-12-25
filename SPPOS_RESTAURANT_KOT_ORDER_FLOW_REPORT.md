# SPPOS – Restaurant POS Order Flow, KOT Printing, Module Access and AJAX Fix

## Root cause: missing Print KOT button
1. `PosController::sendToKitchen()` required the `restaurant.view` permission, while the POS button is shown for restaurant templates. A cashier with `sales.create` but without `restaurant.view` received `Restaurant module is not available.` (HTTP 403), so KOT creation failed and the Print KOT link never rendered.
2. The old send-to-kitchen code created a `KitchenOrder` with only JSON `items` and no `KitchenOrderItem` / `KitchenTicket` / `KitchenTicketItem` rows. The existing KOT print view and KDS could not find ticket items.
3. The AJAX handler opened the KOT in a new tab and refreshed the cart, but did not update the Print KOT button reliably.

## Root cause: Restaurant module error
- POS display used the template layout only.
- `sendToKitchen()` used `ModuleAccessService::allows($context, 'restaurant', 'view')` (permission-gated).
- KOT print route (`RestaurantController::kot`) required `restaurant.orders.view` / `restaurant.view` / `restaurant.manage`.
- The three checks did not match for POS cashiers.

## Fixes
- `sendToKitchen()` now uses the shared `RestaurantOrderService`: creates the order, adds `KitchenOrderItem` rows, and calls `sendKitchen()` to create `KitchenTicket` + `KitchenTicketItem` rows in one transaction.
- Module check now uses the same `allowsBusinessModule(business, 'restaurant')` check as the POS display (business type + module enabled + subscription). `sales.create` is still required.
- KOT print route also accepts `sales.create` for POS cashiers (module, tenant, branch checks unchanged).
- Duplicate prevention: cache lock per session, pending order reuse, and idempotent item matching. Re-clicking returns the existing ticket.
- POS now asks order type (Dine-in / Takeaway / Delivery) in a popup when the first product is added. Dine-in opens a second table popup. Delivery opens a delivery-details popup.
- The permanent order-type/table form in the billing area was removed. A small read-only summary with a "Change" button appears only when the cart has items.
- Order type/table/delivery data is saved in session; reset on clear, hold and checkout; restored on held-order resume.
- Print KOT button appears after successful KOT creation and stays linked to the created ticket. Reprinting uses the same URL and does not create a new order.
- KOT receipt now shows KOT number, order number, order type, table, date/time, items, quantities, modifiers, notes, with 58mm/80mm switch.
- Fixed table availability check so tables with finalized/paid old orders do not block new dine-in orders.

## Files changed
- `app/Http/Controllers/PosController.php`
- `app/Http/Controllers/RestaurantController.php`
- `app/Services/RestaurantOrderService.php`
- `resources/views/tenant/pos/index.blade.php`
- `resources/views/tenant/restaurant/kot.blade.php`

## Tests and checks
- `php artisan test --compact`: 300 passed (3868 assertions).
- `npm run build`: succeeded.
- `php -l` on changed PHP files: no syntax errors.
- Manual HTTP flow verified: login as restaurant owner → add product (dine-in + table) → send kitchen returns `success: true`, KOT-000003 → KOT page returns 200 with business name, KOT #, Order #, DINE IN, Table 5, item → second send returns the same ticket (no duplicate) → POS shows Print KOT link → DB has 1 order item, 1 ticket, 1 ticket item.
- Retail POS verified: no restaurant-only controls render.

## Not completed in this pass
- Full UI restyle of all 45 business-type POS templates and the Admin Dashboard based on `thevsi-kuddi`.
- Real browser UI verification (screenshots / print dialog) was not done; only HTTP-level verification.
- Full AJAX conversion of admin pages was not done.
