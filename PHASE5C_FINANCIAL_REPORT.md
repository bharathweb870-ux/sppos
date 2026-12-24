# Phase 5C Financial Report

## Changes

- CheckoutService::checkout() converted from float arithmetic to bcmath for payments, totals, credit, change.
- Customer outstanding balance and credit limit now use decimal strings.
- Variant stock updates routed through StockService (ledger-backed).

## Changes (updated)

- RefundService now uses bcmath for line refunds, return totals, due reduction, total refund, paid remaining, customer outstanding balance, and refunded total.
- PurchaseOrderService now uses bcmath for line totals and order totals.
- Variant stock reversal/receiving routed through StockService::changeVariant (ledger-backed) in RefundService and PurchaseOrderService.
- PayHere expected amount uses bcmath for tax.

## Remaining

- Concurrent payment tests not added.