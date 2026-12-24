# SPPOS Master Audit

Date: 2026-12-24
Scope: full Laravel 12 multi-tenant SaaS POS codebase in `D:\xampp\htdocs\multi pos`.
Mode: read-only discovery first, then small prioritized corrections with regression tests.

## 1. Codebase discovery (Phase 1)

| Area | Count / evidence |
| --- | --- |
| Routes | 391 registered routes (`php artisan route:list`) in `routes/web.php` (604 lines). No `routes/api.php`. |
| Controllers | 74 controller files in `app/Http/Controllers` (tenant + Admin + Auth). |
| Models | 103 models in `app/Models`. |
| Services | 39 services in `app/Services` (checkout, stock, recipes, plans, modules, industry profiles, platform mail/SMS/payment, etc.). |
| Migrations | 25+ migrations, all `Ran` on local `saas_pos` MySQL (`php artisan migrate:status`). Product/module tables use string keys, not restrictive enums. |
| Views | Tenant, admin and auth Blade views; POS layout uses `posTemplate.layout_key` for layout hints. |
| Tests | 45 test files / 292 test methods before this audit; 298 tests after new coverage. |
| Business types | 45 seeded in `BusinessTypeSeeder`. |
| POS templates | 15 seeded in `PosTemplateSeeder`; every seeded business type references one existing template key. |
| Industry modules | 8 modules in `config/modules.php`: restaurant, grocery, mobile_shop, clothing, service, repair, appointment, rental. |
| Permissions | 146 permission slugs in `config/permissions.php`; scan found all permission slugs used in app/views/routes are defined. Default roles from `config/roles.php`; owner gets `*`. |

### Architecture summary
- **Tenancy**: `IdentifyTenant` fills `TenantContext`; `BelongsToBusiness` global scope + `withoutGlobalScope('business')` for admin/explicit queries. Branch restrictions via `BranchUserAccess`.
- **Subscriptions**: `PlanEntitlements` resolves current active/trial subscription, features and limits (branches, employees, products). `EnsureActiveSubscription`, `EnsureFeature` middleware gate routes.
- **Industry modules**: `ModuleManager::keysForBusinessType()` reads `config/modules.php` or platform overrides in `module_compatibilities`; `ModuleAccessService` checks compatibility + enabled + `industry_modules` feature + permission + branch.
- **Business types / profiles**: `config/industry_profiles.php` maps 45 slugs to 24 profiles (product types, attributes, units, features). Product form/validation, onboarding, product index and CSV import read these profiles.
- **POS templates**: `PosTemplateResolver` picks business template -> business type template -> fallback; views adjust layout/mode for restaurant, variant, serial, batch, unit, wholesale, service, rental.
- **Checkout/stock**: `CheckoutService` in a DB transaction writes Sale/SaleItem/SalePayment, deducts stock (`track_stock`), batches (FEFO), variants, serials, cash movements, kitchen order, and recipe consumption. `RefundService` handles refunds and stock reversal.
- **Industry modules**:
  - Restaurant: tables, modifiers, kitchen tickets, bills/split/merge, KOT, order lifecycle.
  - Grocery: batches/expiry FEFO; Mobile: serials/IMEI/warranty; Clothing: variants + variant stock.
  - Service jobs: catalogue, jobs, assignment, status, charges, payments, attachments, customer history.
  - Repair: devices/vehicles, jobs, approval, charges, payments, warranty claims, service history.
  - Appointment: services, staff, booking/reschedule/cancel/no-show, payments, staff performance, reminders rows.
  - Rental: categories, assets, bookings, agreements, checkout, returns, late fee/deposit settlement, cancel.

## 2. Audit result summary

| Severity | Found | Fixed in this audit | Remaining |
| --- | --- | --- | --- |
| Critical | 2 | 2 | 0 |
| High | 3 | 3 | 0 |
| Medium | 5 | 0 | 5 (documented) |
| Low | 3 | 0 | 3 (documented) |

## 3. Issue register

| ID | Business type | Module | Exact problem | Severity | Affected files | Required correction | Status | Test evidence |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| SEC-01 | All non-restaurant module types | service / repair / appointment / rental | Controllers checked only permission slugs. Owners have all permissions, so any business (for example hardware-store) could open `/appointment`, `/rental`, `/service/*`, `/repair/*` even when the module was not compatible/enabled for its business type. | Critical | `routes/web.php`, `bootstrap/app.php`, new `app/Http/Middleware/EnsureModule.php` | Server-side module middleware using `ModuleAccessService::allowsBusinessModule()` on each module route group. | Fixed | `AppointmentRentalWorkflowTest::test_business_without_industry_modules_cannot_access_module_routes` (403 for all 4). |
| SEC-02 | Rental | rental | `RentalService::book()` accepted any `rental_asset_id`; `createAsset()` accepted foreign `category_id`/`branch_id`; `customer_id` not tenant-checked. Cross-tenant references possible. | Critical | `app/Services/RentalService.php` | Validate asset belongs to active business + status available; validate customer/category/branch belong to business; throw ValidationException. | Fixed | `test_rental_rejects_assets_and_customers_from_another_business`. |
| SEC-03 | Appointment | appointment | `book()` accepted staff/customer/service IDs without tenant ownership check; `createStaff()` accepted non-member user and foreign branch; `reschedule()` accepted foreign staff. | High | `app/Services/AppointmentService.php` | Validate staff, service, customer belong to business; staff user must be active business member; branch must belong to business. | Fixed | `test_appointment_rejects_staff_and_customers_from_another_business`. |
| SEC-04 | Appointment | appointment | `GET /appointment/staff` crashed: controller used `whereHas('businessMemberships')` but `User` relation is `memberships()`. | High | `app/Http/Controllers/AppointmentController.php` | Use `memberships` relation filtered by business and active status. | Fixed | `test_appointment_module_routes_and_booking_lifecycle` renders `/appointment/staff` OK. |
| FUNC-01 | Appointment / Rental | appointment / rental | Static routes (`/appointment/services`, `/appointment/staff`, `/appointment/performance`, `/rental/assets`) were registered after `/{appointment}` / `/{booking}` GET wildcard, so they were captured by model binding and returned 404. | High | `routes/web.php` | Register static routes before wildcard routes. | Fixed | Same lifecycle tests call those URLs and get 200. |
| FUNC-02 | Professional Service Business | appointment | `config/modules.php` listed non-existent slug `professional-service-business`; real slug is `service-business`, so appointment module was not auto-enabled/compatible by default. | High | `config/modules.php` | Use `service-business`. | Fixed | `test_service_business_type_auto_enables_appointment_module`. |
| SEC-05 | Appointment / Rental | appointment / rental | Overlap checks use `lockForUpdate()->exists()`; on most engines this locks no gap, so two concurrent requests can both pass. | Medium | `AppointmentService`, `RentalService` | Add DB-level exclusion/unique strategy or dedicated lock row per staff/asset; add concurrent test. | Open | No concurrent test yet. |
| SEC-06 | Appointment / Rental | appointment / rental | Listing pages scope by business but not by user's branch restriction; a branch-limited user can see other-branch appointments/bookings/assets in these two modules (booking create now checks branch access). | Medium | `AppointmentController::index`, `RentalController::index/assetsIndex/create` | Filter lists by `TenantContext::canAccessBranch` / branch IDs. | Open | Pending branch-isolation test. |
| FUNC-03 | Salon / Spa / Photography / Service | appointment | `appointment_reminders` rows are created, but no scheduler/command sends them. | Medium | `AppointmentService::book`, `routes/console.php` | Add scheduled reminder dispatch using existing `PlatformMailService`/SMS with due filter. | Open | None. |
| FUNC-04 | Wholesale / Distribution | core POS | `minimum_order_quantity` exists as template attribute text only; no cart/checkout enforcement. | Medium | Product/checkout pricing | Add optional MOQ field + cart validation. | Open | None. |
| FUNC-05 | Jewellery | core/template | Metal/purity/weight/making-charge are attributes only; no purity-based price calculation. | Medium | Product, PricingService | Add optional making-charge/purity pricing rule. | Open | None. |
| GAP-01 | Appointment / Rental | appointment / rental | Before this audit there were no automated tests for either module. | Medium | `tests/Feature/Business/AppointmentRentalWorkflowTest.php` | Add lifecycle + isolation + module-gate tests. | Fixed | 6 tests, 47+ assertions (with related suites 22 passed / 237 assertions). |
| GAP-02 | All | core | Module access for service/repair previously relied on permission only; now fixed in SEC-01. | Low | See SEC-01 | Same as SEC-01. | Fixed | Same test. |
| GAP-03 | Catering | catering template | `catering-pos` has `default_modules: []`; catering profile has `recipes` feature but no dedicated booking/event module. Uses core products/recipes/POS with event note. | Low | `PosTemplateSeeder`, `config/industry_profiles.php` | Confirm with product owner if an event-booking module is required. | Open (by design note) | None. |
| GAP-04 | All | POS UI | All 15 templates are seeded and resolved; layouts share one POS Blade with layout hints (column widths, hints, pickers). `layout_key` is not a separate custom page per template. | Low | `resources/views/tenant/pos/index.blade.php`, `payment.blade.php` | Document as intended lightweight template model; extend only if specific UI per template is requested. | Open (informational) | Template verification tests exist from prior phases; not re-run individually. |

## 4. Cross-module integration verification (Phase 3)

| Flow | Status | Evidence |
| --- | --- | --- |
| Product -> Recipe -> POS -> Kitchen -> Inventory | Verified, improved | Existing `Phase3ProductInventoryTest` recipe tests + new `PreparedFoodProductTest` (POS sale deducts ingredients once, kitchen-complete timing deducts once, no double deduct). `RestaurantController::updateOrder` now calls idempotent `deductForKitchenOrder` for ticket-less orders. |
| Product -> Variant -> Warehouse -> Branch | Verified | `VariantAllocationTest`, `VariantIndexTest`, `VariantMergeTest`, `Phase3ProductInventoryTest` warehouse transfer tests pass. |
| Purchase Order -> Goods Receipt -> Inventory | Verified | `InventoryPurchasingTest`, `Phase3ProductInventoryTest` PO receive test pass. |
| POS Sale -> Payment -> Invoice -> Reports | Verified | `PosCheckoutTest`, `ReportsAndNotificationsTest`, `ShopTypeRolesPaymentHoldTest` pass. |
| Refund -> Payment Reversal -> Stock Reversal | Verified | `ReturnsRefundsTest`, `LegacyRefundTest` pass. |
| Service Job -> Technician -> Completion -> Invoice | Verified | `ServiceJobLifecycleTest` 5 tests pass. |
| Repair Job -> Spare Parts -> Stock Deduction -> Warranty | Verified | `RepairJobLifecycleTest` 6 tests pass (including vehicle history/warranty). |
| Rental -> Booking -> Deposit -> Return -> Settlement | Verified | New `AppointmentRentalWorkflowTest` rental lifecycle test passes. Deposit is recorded on booking/return settlement record. |
| Appointment -> Service -> Staff -> Payment | Verified | New appointment lifecycle test passes. Reminder dispatch remains open (FUNC-03). |

## 5. Final status
- Critical and high findings discovered in this audit are fixed and covered by tests.
- Medium/low findings are documented above and in the companion reports.
- Full verification results are in `FINAL_VERIFICATION_REPORT.md`.
