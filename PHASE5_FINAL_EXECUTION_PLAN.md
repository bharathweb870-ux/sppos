# SPPOS Phase 5 Final Execution Plan

## 1. Objective

Complete the remaining Phase 5 work for SPPOS without rebuilding the application. Preserve all existing data, IDs, routes, and tests. Prioritize security, financial integrity, inventory consistency, and production readiness. Document industry workflow gaps honestly.

## 2. Execution Order

1. Inspect current code and reports (done).
2. Create this plan (done).
3. Phase 5A: verify tenant/branch isolation; add IDOR coverage where feasible.
4. Phase 5B: verify subscription lifecycle and PayHere (already fixed tax; verify tests).
5. Phase 5C: convert RefundService and PurchaseOrderService to bcmath; route variant stock through StockService; add financial tests.
6. Phase 5D: verify inventory consistency; add variant/batch tests.
7. Phase 5E: keep coverage matrix current; classify all 45 business types.
8. Phase 5F: document service/rental/repair/appointment as not yet implemented (no duplicate engines).
9. Phase 5G: platform admin and notification reliability.
10. Phase 5H: performance review (basic).
11. Phase 5I: production docs and backup/restore.
12. Run full regression, build, lint, schedule check.
13. Final completion report.

## 3. Scope Decisions

- No destructive migrations.
- No new industry modules beyond existing four unless safe and tested.
- Industry workflows beyond restaurant, grocery, mobile_shop, clothing remain NOT IMPLEMENTED and are documented as limitations.
- All financial calculations must use BCMath.
- All stock changes must use StockService.

## 4. Deliverables

- PHASE5_FINAL_EXECUTION_PLAN.md (this file)
- Updated PHASE5_FINAL_COMPLETION_REPORT.md
- Phase reports already present; update as needed.
- Production documentation files.

## 5. Risks

- Cross-tenant exposure if filters missed.
- Float rounding in refunds/purchases.
- Variant stock ledger bypass.
- Industry workflow gaps for 10 of 45 business types (service-pos and rental-pos).

## 6. Acceptance

- php artisan test --compact passes.
- npm run build passes.
- PHP lint clean.
- php artisan schedule:list shows tasks.
- Reports present and honest.