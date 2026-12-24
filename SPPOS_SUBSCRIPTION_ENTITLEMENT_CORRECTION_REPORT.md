# SPPOS – Subscription & Entitlement Correction Report

Date: 2026-12-24

## Status

No subscription plan records, prices, limits or feature mappings were changed in this phase (per user rule: do not change commercial policy without approval).

## Findings carried forward (from SPPOS_PACKAGE_ENTITLEMENT_AUDIT.md)

- finance feature absent from all plans; finance routes blocked for everyone.
- FREE plan drift (live plan 1 Free_Trial not in seeder; dead flags basic_inventory/basic_reports).
- purchases vs inventory route/nav mismatch.
- industry_modules only on Professional; Starter/FREE lose all industry modules.
- No business-type-to-plan mapping; no downgrade over-limit checks.

## Proposed next steps (awaiting approval)

1. Reconcile feature vocabulary between routes, navigation and plans (finance, purchases, inventory, reports).
2. Decide whether FREE/Starter should include basic batch/expiry safety (data-safety rule) independent of industry_modules.
3. Define business-type-to-plan compatibility matrix (proposal only, no assignment).
4. Add downgrade validation (warn, do not delete data).

## No changes made

All items remain Open. See SPPOS_CORRECTION_PROGRESS.md.
