# SPPOS – Package & Entitlement Audit (Phase 1)

Date: 2026-12-24
Scope: Phase 1 discovery only. No plan price, limit, feature, mapping or subscription rule was changed.

## 1. Evidence base

- Read-only artisan tinker queries against local MySQL `saas_pos`: 4 `subscription_plans`, 4 `subscriptions`, 4 `businesses`.
- Static: `SubscriptionPlanSeeder`, `PlanEntitlements`, `EnsureFeature`, `EnsureActiveSubscription`, `EnsureModule`, `ModuleAccessService`, `ModuleManager`, `BusinessProvisioner`, `ModuleController`, `SubscriptionController`, `routes/web.php`, `config/navigation.php`.
- `php artisan test` → **298 passed, 3862 assertions, exit 0**; related tests: `AdminPlansAndSubscriptionsTest`, `BranchManagementTest::test_plan_limit_blocks_new_branches`, `EmployeeManagementTest::test_employee_plan_limit_is_enforced`, `ProductCatalogTest::test_product_plan_limit_is_enforced`, `OnboardingTest` plan limit tests, `AppointmentRentalWorkflowTest::test_business_without_industry_modules_cannot_access_module_routes`, `ShopTypeModuleAutoEnableTest`, `PayHereSubscriptionTest`, `AuditRegressionTest` subscription/payment tests.
- **Suggested Package column:** the user's requirements table was **not present** in workspace or chat history. Therefore "differences between actual packages and Suggested Package column" cannot be assessed; this report lists actual packaging and structural differences versus the earlier master spec Section 17 requirements only.

## 2. Actual plan records (live database vs seeder)

Seeded plans (`SubscriptionPlanSeeder`): `trial` Free Trial (inactive), `starter` Starter, `professional` Professional. Live DB has an additional drifted plan and differs in name/slug/features/limits.

| Plan ID | Live name | Live slug | Active | Monthly / Annual | Limits branches / employees / products | Features (JSON) | Match with seeder |
|---|---|---|---|---|---|---|---|
| 1 | FREE | `Free_Trial` | Yes | 0.00 / 0.00, trial 14 days | 2 / 3 / 200 | `core`, `pos`, `products`, `categories`, `customers`, `sales`, `cash_registers`, `basic_inventory`, `stock_adjustments`, `barcode`, `receipts`, `basic_reports` | **No** — not in seeder; slug casing/name differs; feature set differs |
| 2 | Starter | `starter` | Yes | 19.00 / 190.00, trial 14 | 2 / 10 / 2000 | `core`, `pos`, `inventory`, `purchases`, `reports` | Yes |
| 3 | Professional | `professional` | Yes | 49.00 / 490.00, trial 14 | 10 / 100 / 50000 | `core`, `pos`, `inventory`, `purchases`, `reports`, `industry_modules` | Yes |
| 4 | Free Trial | `trial` | **No** | 0.00 / 0.00, trial 14 | 2 / 3 / 100 | `core`, `pos` | Yes |

Database columns: `name, slug, monthly_price, annual_price, trial_days, max_branches, max_employees, max_products, features, is_active`. There are **no** storage, invoice-count, API or business-type columns.

Live subscriptions (read-only):
- Business 1 "Demo Mart" (`retail-store`): trial on plan 1 FREE (`Free_Trial`), trial ends 2027-01-05.
- Business 2 "Test Restaurant" (`restaurant`): trial on plan 3 Professional.
- Business 3 "bh" (`restaurant`): **pending** on plan 2 Starter.
- Business 4 "bh" (`restaurant`): **active** on plan 2 Starter.

## 3. How entitlements are enforced

| Layer | Behaviour | Status / risk |
|---|---|---|
| `PlanEntitlements` | `isEntitled()` true only for active subscription with future/null `ends_at`, or trial with future/null `trial_ends_at`. `features()` returns plan features. `hasFeature()` checks array membership. Limits: `max_branches`, `max_employees`, `max_products`; count checks in `canAdd*`. | Implemented and unit/feature tested for limits, expiry, PayHere activation. |
| `subscription` middleware (`EnsureActiveSubscription`) | Applied to all verified tenant routes. If not entitled, blocks all except allowlist (subscription select/checkout/status/upgrade, verification, logout, logo, business chooser/switch, home). Owner redirected to checkout/status/index; non-owner to home. | Implemented; tests `PayHereSubscriptionTest::test_expired_subscription_is_not_entitled`, `OnboardingTest::test_expired_trial_blocks_wizard_additions`, `AccessControlTest::test_suspended_business_is_blocked`. |
| `feature:<name>` middleware (`EnsureFeature`) | Checks `isEntitled` then `hasFeature` for each listed feature. Applied route groups: `core` (dashboard, onboarding, branches, employees, roles, settings, modules, batches, variants, serials, brands, attributes, units, price lists, recipes, products, categories), `pos` (POS, cash registers), `inventory` (suppliers, POs, inventory, warehouses, warehouse transfers, stock transfers), `finance` (expenses, customer/supplier payments, ledger, finance reports), `reports` (reports, alerts), `industry_modules` (restaurant, service, repair, appointment, rental route groups). | Implemented server-side; missing feature redirects to `subscription.upgrade`. |
| `module:<key>` middleware + controller guards | `EnsureModule` checks `allowsBusinessModule`: business-type compatibility AND module enabled AND `hasFeature('industry_modules')`. `BatchController`, `SerialController`, `VariantController`, `RestaurantController`, `ServiceJobController`, etc. call `ModuleAccessService::authorize` (module + permission + branch). | Implemented and tested (`AppointmentRentalWorkflowTest::test_business_without_industry_modules_cannot_access_module_routes`, `ShopTypeModuleAutoEnableTest`). |
| `ModuleManager` | Compatibility = `config/modules.php` unless `module_compatibility` override rows exist; 0 overrides live. `BusinessProvisioner` auto-enables all compatible modules for new business types. `ModuleController@toggle` blocks incompatible module and requires `industry_modules` feature. | Implemented. |
| UI-only hiding | Sidebar/nav shows items filtered by permission + feature + module (`layouts/app.blade.php`, `layouts/pos.blade.php`, `config/navigation.php`). | Not relied on alone for main groups; but see dead flags and gaps below. |

## 4. Feature names: checked vs dead flags

Features actually checked by middleware/controllers/navigation:
- `core`, `pos`, `inventory`, `purchases` (routes `purchase-orders` use `feature:inventory`; `config/navigation.php` requires `purchases` for Purchase orders — **inconsistency**: route gate uses `inventory`, nav uses `purchases`), `finance`, `reports`, `industry_modules`.

Features present in live plans but **never checked anywhere in `app/` or `routes/`** (verified by grep `hasFeature(` and `feature:`):
- `products`, `categories`, `customers`, `sales`, `cash_registers`, `basic_inventory`, `stock_adjustments`, `barcode`, `receipts`, `basic_reports` (all only on live FREE plan).

Consequences:
1. **`finance` is absent from every plan (all 4 records and seeder).** Every `/expenses`, `/customer-payments`, `/supplier-payments`, `/finance/ledger`, `/finance/reports` route requires `feature:finance`; therefore **no plan can use finance features**, and the admin sidebar hides them for everyone. Direct URL redirects to `subscription.upgrade` (not 403) and upgrade page finds no plan with `finance` and falls back to all plans.
2. **FREE plan (`Free_Trial`) features do not match route checks:** it has `basic_inventory` and `basic_reports`, not `inventory`/`reports`/`purchases`/`finance`/`industry_modules`. Result: FREE businesses get `core` + `pos` only; inventory, suppliers, purchase orders, warehouses, transfers, reports, alerts are all blocked despite "basic_inventory/basic_reports" flags. Demo Mart (business 1) is on this plan.
3. **`purchases` vs `inventory` gate mismatch:** purchase-order routes sit inside `feature:inventory`; nav requires `purchases`. A plan with `inventory` but not `purchases` would allow direct URL to POs while hiding the menu; current Starter/Professional have both, FREE has neither, so not exploitable in current data but a latent inconsistency.
4. **`industry_modules` only on Professional:** every industry module (restaurant, grocery/batch, mobile_shop/serial, clothing/variant, service, repair, appointment, rental) is unavailable on Starter and FREE. For Starter businesses, batch/expiry checks are skipped in checkout, serial/IMEI/variant admin routes 403, and service/rental/repair/appointment modules cannot be opened. Starter still charges for "inventory" but industry-specific workflows are excluded.
5. **Limits are not checked for existing data on downgrade:** `SubscriptionController@select` creates a pending subscription on any active plan and activates on payment without checking existing branches/employees/products against the new plan's limits. Creation limits only block adding more later. No proration/invoice adjustment logic; plan change is self-service by owner.
6. **No business-type-to-plan mapping:** any business type can buy any active plan. Master spec Section 17 lists "Available business types" per plan; not implemented in schema/UI/enforcement.
7. **Limits implemented:** branches, employees, products only. Storage, invoices/month, API, multi-branch feature flags, advanced reports as separate flags are not implemented as limits/flags (multi-branch is only bounded by branch count; reports is one flag).
8. **Expired subscription:** tenant routes blocked, renewal/payment/status allowed, logout allowed, data preserved. Platform admin separate guard (`auth:platform_admin` + `platform.admin`, `platform.role`) unaffected by tenant subscription. Tests pass.
9. **Direct URL/API risk summary:** main feature groups and module routes are server-enforced (`subscription` + `feature:` + `module:`/controller guards), so hidden-menu bypass is limited. The real gaps are package-content gaps above (finance never granted; FREE flags dead; purchases/inventory inconsistency) and missing type↔plan constraints, not simple menu hiding.
10. **UI-only restrictions found:** POS product Add button stock check (not entitlement); POS variant/serial picker availability derived from template `inventory_mode` without checking module compatibility/entitlement (e.g. jewellery serial picker visible on plans/modules without serial access); `ModuleController@index` lists all 8 modules to every business regardless of compatibility (flags show enabled state only; toggle still enforces).

## 5. Business type ↔ plan/feature entitlement matrix (all 45 types)

Global rule for every row: actual available plans = all active plans (`Free_Trial` FREE, `starter` Starter, `professional` Professional). No plan is mapped to a specific type. "Enabled" = what the plan feature set permits; "Blocked" = route/module denies. UK = unavailable on Starter/FREE due to missing `industry_modules`.

| # | Business type | Required features / modules per master spec | Enabled on active plan | Blocked / missing entitlement checks | Direct URL risk / notes |
|---|---|---|---|---|---|
| 1 | restaurant | core, pos, inventory?, reports?, restaurant module | core+pos on all active; inventory+purchases+reports on Starter+; restaurant module on Professional | Restaurant tables/KOT/modifiers/kitchen blocked on Starter/FREE (needs Professional); reports blocked on FREE | Module routes double-gated; safe; `/restaurant/*` 403 without module; `AutoEnable` tests verify |
| 2 | cafe | same as restaurant + cafe attributes | same as #1 | restaurant module needs Professional | same as #1 |
| 3 | fast-food-takeaway | restaurant module, bundles | same as #1 | restaurant module needs Professional; bundle stock deduction missing (not entitlement) | same as #1 |
| 4 | bakery | grocery module (batch/expiry), recipes, production | recipes on all active; grocery module on Professional | batch admin + FEFO/expiry blocked on Starter/FREE; production missing | Phase3 batch route requires module; tested |
| 5 | ice-cream-juice-shop | grocery module, recipes | same as #4 | same as #4 | same as #4 |
| 6 | catering-business | events (no module exists), recipes | core+pos all; reports Starter+ | no entitlement exists for event workflows; service products non-stock (UI block) | No module to bypass |
| 7 | food-truck | restaurant module, registers | same as #1 | restaurant module needs Professional | same as #1 |
| 8 | clothing-store | clothing module (variants), inventory, reports | clothing module Professional; inventory/purchases/reports Starter+ | variants admin/POS variant stock module blocked on Starter/FREE | VariantController module guard; tests pass |
| 9 | footwear-shoes | clothing module | same as #8 | same as #8 | same as #8 |
| 10 | bags-accessories | clothing module | same as #8 | same as #8 | same as #8 |
| 11 | cosmetics-beauty-products | grocery module | Professional | batches/expiry blocked Starter/FREE | BatchController guard |
| 12 | retail-store | core, pos, inventory, reports | core+pos all; inventory/purchases/reports Starter+ | FREE loses inventory/reports despite `basic_inventory`/`basic_reports` flags (Demo Mart) | Route gates work |
| 13 | gift-novelty-shop | core, pos | core+pos all | no module; none | — |
| 14 | toy-shop | core, pos | core+pos all | none | — |
| 15 | bookshop-stationery | core, pos | core+pos all | none | — |
| 16 | grocery-store | grocery module (batch/expiry/FEFO) | Professional | batch admin and FEFO/expiry blocked Starter/FREE | BatchController + checkout module check |
| 17 | supermarket | grocery module + wholesale pricing | Professional for module; price lists core | same as #16 | same as #16 |
| 18 | mini-market | grocery module per config | Professional | batch blocked Starter/FREE; template doesn't show batch | same as #16 |
| 19 | pharmacy | grocery module + restricted item permissions | Professional | batch/expiry blocked Starter/FREE; controlled-item permission absent entirely | Same; no extra permission exists |
| 20 | pet-shop | grocery module (grooming not mapped) | Professional | batch blocked Starter/FREE; no service entitlement for pet-shop possible | same as #16 |
| 21 | agricultural-farming-supplies | grocery module + restricted chemical permissions | Professional | batch blocked Starter/FREE; restricted permission absent | same as #16 |
| 22 | jewellery-gold-shop | jewellery serial/inventory workflow | core+pos all | product serial manager blocked (mobile_shop not compatible) on all plans; serial picker UI still shown; template `inventory_mode=serial` not entitlement-backed | UI-only serial affordance; backend optional serial_ids |
| 23 | optical-shop | service module, appointments | Professional | service module blocked Starter/FREE; appointment module not compatible on any plan | Service route guard |
| 24 | mobile-phone-shop | mobile_shop module, repairs | Professional | serials/warranty admin blocked Starter/FREE; repair module not compatible on any plan | SerialController guard |
| 25 | computer-electronics | mobile_shop module, repairs | Professional | same as #24; repair not compatible (only computer-mobile-repair type has repair) | same as #24 |
| 26 | electronics-shop | mobile_shop module, repairs | Professional | same as #24 | same as #24 |
| 27 | hardware-store | units/conversion, quotations, delivery | units/product_units core; inventory/purchases Starter+ | no module; quotations/delivery not implemented; POS conversion missing | — |
| 28 | furniture-home-appliances | mobile_shop module (serials/warranty) | Professional | serials/warranty admin blocked Starter/FREE | SerialController guard |
| 29 | automobile-spare-parts | core, pos | core+pos all | no module | — |
| 30 | electrical-supplies | units/conversion | core units; inventory Starter+ | no module; POS conversion missing | — |
| 31 | wholesale-business | price lists, credit, reports | price lists/credit core; reports Starter+ | no module; MOQ/quotations missing; **Starter gets no reports? Starter has reports yes** | — |
| 32 | distribution-supply | inventory, warehouses, PO | Starter+ (`inventory`, `purchases`) | FREE blocked; no module | Purchase-order route uses `inventory` while nav uses `purchases` |
| 33 | import-export-trading | inventory/purchases | Starter+ | FREE blocked; multi-currency missing | same nav/route inconsistency |
| 34 | general-trading | core, pos, inventory, purchasing, reports | core+pos all; rest Starter+ | FREE loses inventory/purchases/reports | — |
| 35 | warehouse-stock-distribution | inventory, warehouses, transfers | Starter+ | FREE blocked; stock counting missing | route/nav mismatch as above |
| 36 | salon-beauty | service + appointment modules | Professional | both modules blocked Starter/FREE | AppointmentRental test verifies no-industry-modules 403 |
| 37 | spa-wellness | service + appointment | Professional | same as #36 | same |
| 38 | automobile-service-garage | service + repair | Professional | both blocked Starter/FREE | ServiceJob/Repair guards |
| 39 | laundry-dry-cleaning | service module | Professional | blocked Starter/FREE | ServiceJob guard |
| 40 | computer-mobile-repair | service + repair | Professional | blocked Starter/FREE; appointment not compatible | guards |
| 41 | printing-copy-shop | service module | Professional | blocked Starter/FREE | guard |
| 42 | photography-studio | service + appointment | Professional | blocked Starter/FREE; rental not compatible | guards |
| 43 | equipment-rental | rental module | Professional | rental blocked Starter/FREE | RentalController guard + AppointmentRental test |
| 44 | cleaning-services | service module | Professional | blocked Starter/FREE | guard |
| 45 | service-business | service + appointment | Professional | blocked Starter/FREE | ServiceJob/Appointment tests |

## 6. Suggested Package comparison

- **Not assessable:** the requirements table with the "Suggested Package" column was not supplied in the workspace/chat. No plan assignments or features were changed.
- Against the earlier master spec Section 17, actual packaging differs as follows:
  - No "available business types" per plan.
  - No storage or invoice limits; only branches/employees/products.
  - "Advanced reports", "multi-branch", "advanced inventory", "finance", "integrations" are not separate plan features except single `reports`/`inventory` flags; `finance` exists as a route feature but no plan includes it.
  - Industry modules are bundled only into Professional (`industry_modules`), so Starter cannot use any industry-specific workflow for 31 types that have one.
  - Live FREE plan is an extra non-seeded record with dead flags; seeded Free Trial is inactive.

## 7. Tests / verification

- Passed: `AdminPlansAndSubscriptionsTest` (plan create/update validation, access), `BranchManagementTest::test_plan_limit_blocks_new_branches`, `EmployeeManagementTest::test_employee_plan_limit_is_enforced`, `ProductCatalogTest::test_product_plan_limit_is_enforced`, `OnboardingTest::test_branch_can_be_added_and_plan_limit_is_enforced`/`test_employee_invite_validates_role_branch_and_plan_limit`/`test_product_plan_limit_is_enforced`/`test_expired_trial_blocks_wizard_additions`, `PayHereSubscriptionTest` (activates, expiry, idempotency, trial→paid), `AuditRegressionTest` subscription/payment/credit tests, `AppointmentRentalWorkflowTest::test_business_without_industry_modules_cannot_access_module_routes`, `ShopTypeModuleAutoEnableTest` all.
- Not tested in Phase 1: live browser checkout of plan upgrade/downgrade for each plan; direct-URL probes for every feature route under each live subscription (static route/middleware inspection used instead); storage/invoice/API limits (not implemented).
