# Restaurant KOT Cart Button Report

## Changes
- Added "Send to Kitchen / Create KOT" button in POS cart footer (restaurant templates only) posting to new route `pos.send-kitchen`.
- `PosController::sendToKitchen()` creates or updates a KitchenOrder from the current cart, stores `pos_pending_kitchen_order_id`, returns KOT URL.
- "Print KOT" link shown in cart when a pending or last kitchen order exists.
- KOT printing reuses `restaurant.orders.kot` route (supports 58mm/80mm, ticket or order items fallback).
- At checkout, pending kitchen order is reused (no duplicate), `sale.kitchen_order_id` backfilled, and `pos_last_kitchen_order_id` set.
- AJAX handling added for send-kitchen form.

## Reprint
- Reprinting opens the same KOT URL without creating new kitchen orders.

## Stock/ingredient safety
- Stock deduction happens once in the normal checkout path; pending kitchen order creation does not deduct stock.
- Recipe deduction happens in checkout path (`recipes->deductForSale`); kitchen-order path not triggered for POS flow.
