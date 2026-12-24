# Security Audit

## Scope
Server-side authorization, tenant isolation, branch isolation, mass assignment, validation, payment callback security, session/auth protections, sensitive data handling. No production data or real payment secrets were used or printed.

## Checks performed
- Route inventory: 391 routes; all tenant routes under `auth` + `verified` + `tenant` + `subscription`; admin panel under `auth:platform_admin` + `platform.admin`; super-admin routes under `platform.role:super_admin`.
- Permission slug consistency: extracted permission checks/usages and compared with `config/permissions.php` (146 slugs). Result: no undefined permission slugs used.
- Mass assignment: models use explicit `$fillable`; controllers set `business_id` directly on models, not from request input. Tenant isolation tests confirm request-supplied `business_id` is ignored.
- PayHere callback (`POST /payments/payhere/notify`): CSRF exempt (required for gateway), but requires `md5sig` signature verified with merchant secret (`hash_equals`), merchant ID match, expected total (including tax) + currency check, locked payment transaction, status code handling. Covered by existing PayHere tests (`PayHereNotifySmokeTest`, `PayHereSubscriptionTest`).
- Platform admin login: MFA email code, throttled login/MFA endpoints; platform role middleware for super-admin-only actions.
- Rate limiting present on register, login, password reset, verification resend; security headers middleware appended globally.
- Secrets: encrypted `mail_api_key`, `payment_*` secrets in `platform_settings`; not exposed in views (shows "Configured").

## Findings

| ID | Area | Problem | Severity | Affected files | Required correction | Status | Test evidence |
| --- | --- | --- | --- | --- | --- | --- | --- |
| SEC-01 | Module authorization | service/repair/appointment/rental routes had permission checks only; owner has `*`, so unsupported business types could open these modules by URL. | Critical | `routes/web.php`, `bootstrap/app.php`, `app/Http/Middleware/EnsureModule.php` | `module:{key}` middleware enforcing compatibility + enabled + subscription before controller. | Fixed | 403 test for hardware-store on 4 module URLs. |
| SEC-02 | Tenant integrity (Rental) | Booking accepted foreign asset IDs; asset creation accepted foreign category/branch; customer unchecked. | Critical | `app/Services/RentalService.php` | Validate every referenced record belongs to active business; require asset status `available`. | Fixed | Rejection test with foreign asset/category. |
| SEC-03 | Tenant integrity (Appointment) | Booking accepted foreign staff/customer/service IDs; staff creation accepted non-member user/foreign branch; reschedule accepted foreign staff. | High | `app/Services/AppointmentService.php` | Ownership/membership checks with ValidationException. | Fixed | Rejection test with foreign staff/user/customer. |
| SEC-04 | Availability / crash | `/appointment/staff` 500 error from undefined relation. | High | `app/Http/Controllers/AppointmentController.php` | Correct relation name + active filter. | Fixed | Route renders OK in test. |
| SEC-05 | Concurrency | Appointment/Rental overlap checks lock no row on non-existent records (`lockForUpdate()->exists()`); race window under concurrent requests. | Medium | `AppointmentService`, `RentalService` | Dedicated lock row or DB constraint/exclusion; add concurrent test. | Open | Not tested concurrently. |
| SEC-06 | Branch isolation | Appointment/Rental list pages not filtered by user's branch restriction (create now enforces branch access). | Medium | `AppointmentController::index`, `RentalController::index/assetsIndex/create` | Filter lists by branch IDs from `TenantContext`. | Open | No branch-limited test for these modules yet. |
| SEC-07 | Module authorization (info) | Grocery/mobile/clothing rely on controller-level module checks (confirmed for restaurant via access service; closed-route behavior tested for related business types). | Low | Batch/Serial/Variant controllers | Confirm/centralize with `module:` middleware later for consistency. | Open (hardening) | `ShopTypeModuleAutoEnableTest` verifies 403 on unrelated module routes. |

## Verified protections (existing tests passing)
- `TenantIsolationTest` (8 tests): cross-business switch blocked, forged session falls back, request business_id ignored, global scope isolation, database blocks cross-tenant role assignment.
- `Security/IDORResourceAccessTest`, `SecurityAndPerformanceTest`, `AccessControlTest`.
- `AdminAccessTest`, `AdminAuthTest`: support admin vs super admin boundaries, MFA login.
- `PayHereNotifySmokeTest`, `PayHereSubscriptionTest`: signature/amount/status callback checks.
- `TenantIsolationTest`, `ProductCatalogTest` cross-tenant product/category blocked (404).
- New `AppointmentRentalWorkflowTest`: module gate + foreign staff/customer/asset/category rejection.

## No live financial transactions were performed. No secrets were printed or modified.
