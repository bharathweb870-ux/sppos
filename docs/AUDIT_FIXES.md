# Audit Fixes

1. Variant cart lines now use `{productId}:{variantId}` keys so variants stay separate.
2. Refunds reverse variant stock, recorded batch allocations, and serials when restocking.
3. Customer credit is rechecked with `lockForUpdate()` inside the checkout transaction.
4. Missing branch variant stock rows are treated as zero; `variant.stock_quantity` is an aggregate.
5. Purchase receiving creates grocery batches and increments variant stock; missing grocery expiry is rejected.
6. Subscription selection allows plan changes, admin PAID activates, REFUNDED revokes access, and current subscription selection is stable.
7. Report ranges convert business timezones to UTC.
8. Sales metrics include `net_sales` and `net_paid`.

Money handling remains unchanged and is a follow-up.
9. A legacy refund is a refund whose sale contains at least one batch-tracked product with no SaleItemBatchAllocation rows; refunds on fully allocated sales and refunds on non-batch products are not counted.
