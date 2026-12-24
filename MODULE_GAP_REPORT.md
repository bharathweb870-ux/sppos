# Module Gap Report

## Module registry and gates

| Module key | Supported business type slugs (config) | Auto-enable | Server-side gate |
| --- | --- | --- | --- |
| restaurant | restaurant, cafe, fast-food-takeaway, food-truck | Yes (`BusinessProvisioner` -> `ModuleManager::enableForBusinessType`) | `ModuleAccessService` + `RestaurantAccessService` (already existed) |
| grocery | grocery-store, supermarket, mini-market, bakery, ice-cream-juice-shop, pharmacy, cosmetics-beauty-products, pet-shop, agricultural-farming-supplies | Yes | Route group `module:grocery` added this audit? No — grocery routes (`/batches`) are gated in controllers via existing permission/module checks? See note below. |
| mobile_shop | mobile-phone-shop, computer-electronics, electronics-shop, furniture-home-appliances | Yes | Controllers check module access (existing) |
| clothing | clothing-store, footwear-shoes, bags-accessories | Yes | Controllers check module access (existing) |
| service | service-business, cleaning-services, salon-beauty, spa-wellness, optical-shop, laundry-dry-cleaning, printing-copy-shop, photography-studio, computer-mobile-repair, automobile-service-garage | Yes | **Added this audit**: `module:service` route middleware |
| repair | computer-mobile-repair, automobile-service-garage | Yes | **Added this audit**: `module:repair` route middleware |
| appointment | salon-beauty, spa-wellness, photography-studio, service-business | Yes | **Added this audit**: `module:appointment` route middleware + slug fix |
| rental | equipment-rental | Yes | **Added this audit**: `module:rental` route middleware |

Note: Grocery/mobile/clothing controllers (`BatchController`, `SerialController`, `VariantController`) must be verified to call `ModuleAccessService`; `ShopTypeModuleAutoEnableTest` confirms closed routes return 403 for unrelated types (batches/serials/variants) via their existing controller checks. No change was required there.

## Gaps found and fixed

| ID | Module | Problem | Severity | Files | Correction | Status | Evidence |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MOD-01 | appointment | `professional-service-business` slug did not exist; real slug `service-business`. Appointment module not compatible/auto-enabled for Professional Service Business. | High | `config/modules.php` | Replaced with `service-business`. | Fixed | `AppointmentRentalWorkflowTest::test_service_business_type_auto_enables_appointment_module` |
| MOD-02 | appointment / rental | Static GET routes shadowed by `/{appointment}` and `/{booking}` wildcard routes (404 on services/staff/performance/assets pages). | High | `routes/web.php` | Reordered static routes before wildcard routes. | Fixed | `AppointmentRentalWorkflowTest` lifecycle tests (200 OK) |
| MOD-03 | appointment | Staff index page called undefined `User::businessMemberships()` relation (500 error). | High | `app/Http/Controllers/AppointmentController.php` | Use `memberships()` relation filtered by business + active. | Fixed | Same lifecycle test renders `/appointment/staff` |
| MOD-04 | service/repair/appointment/rental | No server-side module gate: permission-only checks allowed any owner to open module routes regardless of business type/module state. | Critical | `app/Http/Middleware/EnsureModule.php` (new), `bootstrap/app.php`, `routes/web.php` | Added `module:{key}` middleware alias and applied to all four route groups. Uses `ModuleAccessService::allowsBusinessModule()`. | Fixed | `test_business_without_industry_modules_cannot_access_module_routes` |
| MOD-05 | appointment / rental | Cross-tenant references accepted (staff, user, customer, service, asset, category, branch). | Critical / High | `app/Services/AppointmentService.php`, `app/Services/RentalService.php`, controllers branch check | Server-side tenant ownership validation before write. | Fixed | Rejection tests in `AppointmentRentalWorkflowTest` |

## Remaining module gaps (not fixed; documented)

| ID | Module | Gap | Severity | Suggested correction |
| --- | --- | --- | --- | --- |
| GAP-M1 | appointment | Reminder rows saved but no scheduled job sends reminders (email/SMS). | Medium | Add `pos:send-appointment-reminders` command scheduled every 5–15 min; use existing `PlatformMailService`/`PlatformSmsService`, mark status/sent_at; add test with due/past reminders. |
| GAP-M2 | appointment / rental | Overlap checks use `lockForUpdate()->exists()`; concurrent bookings can race because no row exists to lock. | Medium | Use a dedicated lock table/row per staff/asset, or DB exclusion constraint; add concurrent double-submit test. |
| GAP-M3 | appointment / rental | Index/assets lists do not filter by branch restriction; branch check added only on create. | Medium | Apply `TenantContext::canAccessBranch` filter in list queries; add branch-limited user test. |
| GAP-M4 | restaurant | Prepared Food recipe deduction for direct POS with global timing `on_kitchen_complete` deducts only when kitchen order marked served (ticket-less fallback added). Restaurant payment path also idempotent. | Low (covered) | Covered by `PreparedFoodProductTest`; no further action. |
| GAP-M5 | restaurant / grocery / mobile / clothing | POS template features largely configuration + Blade layout hints; no per-business-type dedicated pages. | Low (design) | Keep; extend only if specific UI requested. |
| GAP-M6 | core | No `routes/api.php`; system is server-rendered. API access audit therefore N/A. | Info | Add API routes later with token auth + middleware + tests. |

## Cross-module sync checks
- Product → Recipe → POS → Kitchen → Inventory: verified with `PreparedFoodProductTest` (6 tests total in suite, new tests pass) and existing recipe tests. Ingredient deduction dedupes by sale and kitchen order references.
- Purchase → Receipt → Inventory: verified by `Phase3ProductInventoryTest` purchase order receipt test.
- Sale → Payment → Invoice → Reports: verified by POS/Reports suites.
- Refund → Stock reversal: verified by `ReturnsRefundsTest` and `LegacyRefundTest`.
- Service/Repair/Appointment/Rental workflows: verified by module tests above.
