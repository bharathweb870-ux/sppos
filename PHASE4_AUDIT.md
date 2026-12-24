# SPPOS Phase 4 Audit – Restaurant Operations & Advanced Order Management

Date: 2026-12-23
Scope: Existing restaurant implementation before Phase 4 changes.

## Existing implementation found

### 1. Restaurant module and compatibility
- Module `restaurant` exists in `config/modules.php` and is compatible with `restaurant`, `cafe`, `fast-food-takeaway`, `food-truck`.
- Module is auto-enabled for those business types by `ModuleManager::enableForBusinessType()`.
- Restaurant POS template `restaurant-pos` (`restaurant_grid`) exists, plus `cafe-pos` and `fast-food-pos`.
- `config/industry_profiles.php` already marks restaurant/cafe/fast food with `recipes` and `modifiers` flags, but no modifier tables existed.

### 2. Existing routes and controller
- `GET /restaurant` -> `RestaurantController@index`
- `POST /restaurant/tables` -> `RestaurantController@storeTable`
- `POST /restaurant/orders` -> `RestaurantController@storeOrder`
- `PUT /restaurant/orders/{order}` -> `RestaurantController@updateOrder`
- `GET /restaurant/orders/{order}/kot` -> `RestaurantController@kot`
- All routes were inside the `interface.admin` middleware group, so cashier POS users could not use the restaurant workspace directly.
- Only two permissions existed: `restaurant.view` and `restaurant.manage`.

### 3. Tables
- Table `restaurant_tables` exists with: business_id, branch_id, name, capacity, status, timestamps.
- Status values were `free` / `occupied`.
- No sections, table numbers, descriptions, active flag, reservation, cleaning or out-of-service concept.
- No visual table dashboard.
- No prevent-duplicate active order check.
- No table transfer, merge, release or cleaning flow.

### 4. Kitchen orders / KOT
- `kitchen_orders` table exists with business_id, branch_id, restaurant_table_id, sale_id, status, notes, fired_at, completed_at, and Phase 2.1 fields: order_type, waiter_id, customer_name, customer_phone, delivery_address, items JSON, kot_printed_at.
- A single `KitchenOrder` is created per sale at POS checkout (restaurant module enabled) or manually via `storeOrder` with no products.
- KOT is the `KitchenOrder` itself. There is no separate KOT ticket record.
- Multiple KOT submissions for one order are not supported. Reprinting/printing updates `kot_printed_at` directly.
- KOT view has 58mm/80mm switch and browser print. It shows items, table, type, waiter, customer, notes. It has no modifiers or item notes and no explicit price suppression test.
- No KDS screen, no polling, no ticket status timestamps.

### 5. Waiter assignment
- `kitchen_orders.waiter_id` exists.
- At POS checkout the cashier user is stored as waiter automatically.
- No waiter selection during order creation, no reassignment, no history, no branch/business validation beyond route auth.

### 6. Shared checkout / sales / payments
- Shared `CheckoutService::checkout()` creates `Sale`, `SaleItem`, `SalePayment`, deducts stock, runs recipe deduction, writes cash movements and creates a `KitchenOrder` when the restaurant module is enabled.
- `sales` has subtotal, discount_total, tax_total, total, paid_total, due_total, change_amount, refunded_total, note, sold_at.
- `sale_payments` supports cash/card/bank_transfer/digital.
- Partial payment currently requires a customer with credit limit. Restaurant orders cannot save without immediate payment, cannot bill later, and have no split bill support.
- No service charge or delivery fee fields.

### 7. Inventory / recipes
- Phase 3 `RecipeService::deductForSale()` deducts ingredients at sale for setting `at_sale`, with double-deduction guard per sale.
- `on_kitchen_complete` setting exists in business settings but no kitchen-completion trigger existed.
- Stock changes go through `StockService::change()` with movement ledger.

### 8. Product modifiers / variations
- `product_variants` exists for clothing size/color stock.
- No restaurant modifier groups, options, required/min/max rules, product assignment, pricing snapshot or sale item modifier records.
- POS cart supports product, quantity, variant, serial, discount only. No modifiers.

### 9. Reports
- Generic sales/inventory/purchase/finance reports exist in `ReportController` / `ReportService`.
- No restaurant-specific reports (order type, table, waiter, modifiers, kitchen prep time, cancelled orders, delivery performance, outstanding restaurant payments).

### 10. Existing tests
- `ShopTypeModuleAutoEnableTest` covers restaurant module auto-enable, table create, POS checkout with table/order type, legacy KOT route and status update (`free` table after `served`).
- `Phase21IntegrationTest` covers restaurant POS template, table/order type fields at payment, and restaurant module route access.
- Baseline suite before Phase 4: 252 passed (3,528 assertions).

## Gaps to implement in Phase 4

- 4A: table sections, full table CRUD/statuses, visual dashboard, duplicate active order guard, transfer, merge, cleaning/release.
- 4B: persistent restaurant orders with items, dine-in/takeaway/delivery fields, waiter selection/reassignment/history, additional items, cancellation, order tracking.
- 4C: multiple KOT tickets per order, ticket numbers, ticket items with modifiers/notes, status timestamps, 58/80 print and reprint without duplication.
- 4D: `/restaurant/kitchen` KDS with polling, accept/prepare/ready/cancel, item ready, timers, full-screen, sound option, authorization and tenant isolation.
- 4E: modifier groups/options, required/min/max, defaults, pricing server-side, product assignment, POS dialog, historical sale item modifiers.
- 4F: preliminary/final bill, service charge/delivery fee, shared sale/payment flow, split bills (equal/items/custom), partial payments, outstanding balance, receipt.
- 4G: kitchen-complete recipe deduction trigger without double deduction, rollback on shortage, stock movements preserved.
- 4H: restaurant reports with filters, tenant and branch isolation.
- Permissions: granular `restaurant.*` permissions, module/subscription/permission/branch checks, new waiter and kitchen staff roles.

## Reuse decisions

- Keep `kitchen_orders` as the restaurant order header for backward compatibility.
- Add `kitchen_order_items` and `kitchen_tickets` / `kitchen_ticket_items` for multi-item orders and multiple KOT submissions.
- Keep legacy `free` value as "Available" in UI so existing data and tests are preserved.
- Keep existing route names and legacy KOT/status behavior working.
- Extend `CheckoutService` for restaurant bill finalization and payments instead of creating a second payment engine.
- Reuse `Sale`, `SaleItem`, `SalePayment`, `StockService`, `RecipeService`, `CashRegisterService` and existing reports layout.
