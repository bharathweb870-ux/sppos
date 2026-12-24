# Phase 5 Remaining Execution Plan

## Phase 5A Security
- Add IDOR tests for products, customers, suppliers, purchases, expenses, employees, warehouses, transfers, reports, settings.
- Audit every withoutGlobalScope('business') call site.

## Phase 5B Subscription/PayHere
- Add lifecycle tests: registration, trial, payment, notify, renewal, expiry, downgrade.
- Verify PayHere server-side notification is authoritative.

## Phase 5C Financial
- Add decimal rounding, partial/full refund, duplicate payment tests.
- Verify all financial paths use BCMath.

## Phase 5D Inventory
- Add batch/serial/warehouse/branch consistency tests.
- Add concurrency tests.

## Phase 5E Templates
- Test all 15 templates against real workflows.
- Fix layout/product/cart defects.

## Phase 5F Business Types
- Implement or document service/rental/repair/appointment workflows.
- Keep 45-type mapping unchanged.

## Phase 5G Platform/Notifications
- Migrate email/SMS to queues with retries.
- Verify credential encryption.

## Phase 5H Performance
- Paginate lists, fix N+1, add indexes, measure.

## Phase 5I Production/Backup
- Complete restore drill documentation (done).
- Verify queue/scheduler on hosting.

## Acceptance
- All tests pass, build passes, lint clean, scheduler verified.