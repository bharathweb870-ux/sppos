# SPPOS Phase 5 Master Implementation Plan

## 1. Scope

Improve the existing SPPOS application into a secure, financially accurate, inventory-consistent, multi-industry SaaS POS. No rebuild. Preserve records, IDs, routes, tests.

## 2. Phases and Order

| Phase | Name | Priority | Complexity |
|---|---|---|---|
| 5A | Security and Tenant Isolation | Critical | High |
| 5B | Subscription and Entitlements | High | Medium |
| 5C | Financial and Payment Integrity | High | Medium |
| 5D | Inventory and Data Consistency | High | High |
| 5E | Industry Workflow Completion | High | High |
| 5F | Platform Admin and Notifications | Medium | Medium |
| 5G | Performance and Scalability | Medium | Medium |
| 5H | Production Deployment and Backup | High | Medium |

Dependencies: 5A before all. 5C depends on 5D ledger. 5B depends on 5A. 5F depends on queue infra (5H). 5G after functional phases.

## 3. Subphase Breakdown

### 5A Security and Tenant Isolation
- 5A.1 Review all withoutGlobalScope('business') occurrences (143 controllers, 150 services). Verify business_id filter.
- 5A.2 IDOR tests for products, customers, suppliers, sales, purchases, expenses, employees, warehouses, transfers, inventory, restaurant orders, KOT, reports, settings, subscriptions.
- 5A.3 Branch access checks on all branch-scoped reads/updates/deletes.
- 5A.4 Backend permission enforcement; cashier vs admin separation.
- 5A.5 File upload security (path traversal, authorization).
- 5A.6 Automated security tests.

### 5B Subscription and Entitlements
- 5B.1 Lifecycle verification (trial, pending, activation, renewal, upgrade, downgrade, expiry, cancellation, reactivation).
- 5B.2 PayHere: align amount (with tax) across checkout, payment record, notify; verify currency, merchant, signature, status; idempotent notify; server-side authoritative.
- 5B.3 Plan entitlements enforced backend.
- 5B.4 Downgrade handling (no deletes, block new over-limit).

### 5C Financial Integrity
- 5C.1 Convert float to bcmath in CheckoutService, RefundService, PurchaseOrderService, customer credit.
- 5C.2 POS checkout totals reconciliation.
- 5C.3 Refunds/returns full+partial, stock restore, idempotency.
- 5C.4 Customer credit ledger.
- 5C.5 Financial tests.

### 5D Inventory Consistency
- 5D.1 Central stock (StockService) for all changes.
- 5D.2 Variant stock through ledger (add StockService::changeVariant).
- 5D.3 Warehouse/branch consistency.
- 5D.4 Batch/expiry FEFO/FIFO.
- 5D.5 Serial/IMEI/warranty.
- 5D.6 Concurrency (transactions, row locks, atomic updates).
- 5D.7 Inventory tests.

### 5E Industry Workflows
- 5E.1 Shared architecture preserved.
- 5E.2 Coverage matrix for 45 business types.
- 5E.3 Service management workflow.
- 5E.4 Repair/job management.
- 5E.5 Rental management.
- 5E.6 Appointment management.
- 5E.7 Bakery/production.
- 5E.8 Grocery weight/scale.
- 5E.9 Clothing variant matrix.
- 5E.10 Wholesale/hardware tier pricing + unit conversion.
- 5E.11 Compatibility verification.

### 5F Platform Admin and Notifications
- 5F.1 Platform admin boundaries documented.
- 5F.2 Module compatibility (DB vs config decision).
- 5F.3 Queue email/SMS; retries, failure handling, monitoring.
- 5F.4 Credential protection (no plaintext fallback).
- 5F.5 Notifications list.

### 5G Performance
- 5G.1 DB performance (N+1, indexes, pagination).
- 5G.2 Dashboard caching (tenant-safe keys).
- 5G.3 KDS polling optimization.
- 5G.4 Cache/session drivers.
- 5G.5 Load testing scenarios.

### 5H Production Deployment and Backup
- 5H.1 Hosting compatibility review.
- 5H.2 Backup system (DB + files, daily, retention, verify).
- 5H.3 Restore procedure tested in separate env.
- 5H.4 Scheduler tasks.
- 5H.5 Queue workers docs.
- 5H.6 Documentation set.

## 4. Database Impact

- No destructive operations. Additive migrations only where needed (e.g., maybe tax column on subscription_payments - avoided by computing in notify).
- New tables only for new modules if implemented (service/rental/repair) - deferred.

## 5. Testing Strategy

- Extend existing PHPUnit feature tests. No weakening.
- Add security/IDOR tests, financial tests, inventory tests, concurrency tests.
- Run full suite after each phase.

## 6. Risk Assessment

- Cross-tenant exposure from missed filters (High).
- Float rounding (High).
- Variant stock ledger bypass (High).
- PayHere amount mismatch (High).
- Incomplete industry workflows (High).
- No scheduler/backups (Medium).
- KDS polling load (Medium).

## 7. Estimated Complexity

- 5A: High (2-3 days)
- 5B: Medium (1-2 days)
- 5C: Medium (1-2 days)
- 5D: High (2-3 days)
- 5E: High (1-2 weeks)
- 5F: Medium (1-2 days)
- 5G: Medium (1-2 days)
- 5H: Medium (1-2 days)

## 8. Execution Order

5A -> 5B -> 5C -> 5D -> 5E -> 5F -> 5G -> 5H. Stop on critical failure.